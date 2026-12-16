<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Pos\Contracts\ReturnDirectory;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\Pos\Contracts\SaleLineData;
use FountainTrade\Pos\Contracts\SaleReturnLineData;
use FountainTrade\ReceiptData\Contracts\ReceiptDataPreview;
use FountainTrade\ReceiptData\Contracts\ReceiptDataPreviewUnavailable;

final readonly class BuildReceiptDataPreview
{
    public function __construct(
        private SaleDirectory $sales,
        private ReturnDirectory $returns,
        private VatRateResolver $vatRates,
        private TenantContext $tenantContext,
        private NavVatCategoryMappings $vatCategoryMappings,
    ) {}

    public function forDate(CarbonImmutable $date): ReceiptDataPreview
    {
        $applicableDate = $date->setTimezone('Europe/Budapest')->startOfDay();
        $sales = $this->sales->between($applicableDate, $applicableDate->endOfDay());
        $returns = $this->returns->between($applicableDate, $applicableDate->endOfDay());
        $currencyCodes = [];

        foreach ($sales as $sale) {
            $currencyCodes[$sale->currencyCode] = true;
        }

        foreach ($returns as $return) {
            $currencyCodes[$return->currencyCode] = true;
        }

        if (array_diff(array_keys($currencyCodes), ['HUF']) !== []) {
            throw ReceiptDataPreviewUnavailable::unsupportedCurrency();
        }

        $categories = [];
        $findings = new PreviewFindings;
        $lookups = new PreviewLookups;
        $serialRange = new ReceiptSerialRange;
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);

        foreach ($sales as $sale) {
            if (! $serialRange->add($sale->receiptNumber)) {
                $findings->missingSaleSerial = true;
            }

            $documentAmounts = VatAmounts::zero();
            $documentKeys = [];

            foreach ($sale->lines as $line) {
                $amounts = $this->lineAmounts($line, $findings);
                $documentAmounts = $documentAmounts->plus($amounts);
                $key = $this->addLine($categories, $line, $amounts, false, $tenantId, $sale->completedAt, true, $findings, $lookups);
                $documentKeys[$key] = ($documentKeys[$key] ?? 0) + $amounts->gross;
            }

            $categories = $this->allocateRounding($categories, $documentKeys, false, $sale->roundingTotal);

            $this->assertDocumentTotals($documentAmounts, new VatAmounts($sale->netTotal, $sale->vatTotal, $sale->grossTotal), $findings);
        }

        foreach ($returns as $return) {
            if (! $serialRange->add($return->receiptNumber)) {
                $findings->missingModifyingSerial = true;
            }

            $sale = $lookups->sale($this->sales, $return->saleId);
            $originalDate = $sale->completedAt ?? $applicableDate;
            $documentAmounts = VatAmounts::zero();
            $documentKeys = [];

            foreach ($return->lines as $line) {
                $amounts = $this->lineAmounts($line, $findings);
                $documentAmounts = $documentAmounts->plus($amounts);
                $key = $this->addLine($categories, $line, $amounts->negated(), true, $tenantId, $originalDate, $sale !== null, $findings, $lookups);
                $documentKeys[$key] = ($documentKeys[$key] ?? 0) + $amounts->gross;
            }

            $categories = $this->allocateRounding($categories, $documentKeys, true, -$return->roundingTotal);

            $this->assertDocumentTotals($documentAmounts, new VatAmounts($return->netTotal, $return->vatTotal, $return->grossTotal), $findings);
        }

        $vatCategories = [];
        $total = VatAmounts::zero();
        $totalRounding = 0;

        foreach ($categories as $category) {
            $categoryTotal = $category['sale']->plus($category['modifying']);
            $total = $total->plus($categoryTotal);
            $categoryRounding = $category['sale_rounding'] + $category['modifying_rounding'];
            $totalRounding += $categoryRounding;
            $vatCategories[] = [
                'vat_rate_basis_points' => $category['vat_rate_basis_points'],
                'vat_rate_code' => $category['vat_rate_code'],
                'vat_treatment' => $category['vat_treatment'],
                'nav_category_name' => $category['nav_category_name'],
                'sale_net_minor' => $category['sale']->net,
                'sale_vat_minor' => $category['sale']->vat,
                'sale_gross_minor' => $category['sale']->gross,
                'modifying_net_minor' => $category['modifying']->net,
                'modifying_vat_minor' => $category['modifying']->vat,
                'modifying_gross_minor' => $category['modifying']->gross,
                'total_net_minor' => $categoryTotal->net,
                'total_vat_minor' => $categoryTotal->vat,
                'total_gross_minor' => $categoryTotal->gross,
                'sale_rounding_minor' => $category['sale_rounding'],
                'modifying_rounding_minor' => $category['modifying_rounding'],
                'total_rounding_minor' => $categoryRounding,
                'sale_settled_minor' => $category['sale']->gross + $category['sale_rounding'],
                'modifying_settled_minor' => $category['modifying']->gross + $category['modifying_rounding'],
                'total_settled_minor' => $categoryTotal->gross + $categoryRounding,
            ];
        }

        usort($vatCategories, static function (array $left, array $right): int {
            if ($left['vat_rate_basis_points'] !== $right['vat_rate_basis_points']) {
                return $left['vat_rate_basis_points'] <=> $right['vat_rate_basis_points'];
            }

            return [$left['vat_rate_code'] ?? '', $left['nav_category_name'] ?? '']
                <=> [$right['vat_rate_code'] ?? '', $right['nav_category_name'] ?? ''];
        });

        $startSerialNumber = $serialRange->start();

        if ($startSerialNumber === null && ! $findings->missingSaleSerial && ! $findings->missingModifyingSerial && ($sales !== [] || $returns !== [])) {
            $findings->unusableSerialRange = true;
        }

        return new ReceiptDataPreview(
            applicableDate: $applicableDate,
            currencyCode: 'HUF',
            saleDocumentCount: count($sales),
            modifyingDocumentCount: count($returns),
            totalNetMinor: $total->net,
            totalVatMinor: $total->vat,
            totalGrossMinor: $total->gross,
            vatCategories: $vatCategories,
            blockingRequirements: $this->blockingRequirements($sales !== [] || $returns !== [], $findings),
            startSerialNumber: $startSerialNumber,
            totalRoundingMinor: $totalRounding,
            totalSettledMinor: $total->gross + $totalRounding,
        );
    }

    private function lineAmounts(SaleLineData|SaleReturnLineData $line, PreviewFindings $findings): VatAmounts
    {
        $amounts = new VatAmounts($line->netTotal, $line->vatTotal, $line->grossTotal);

        if (! $amounts->isBalanced()) {
            $findings->inconsistentAmounts = true;
        }

        return $amounts;
    }

    private function assertDocumentTotals(VatAmounts $fromLines, VatAmounts $stored, PreviewFindings $findings): void
    {
        if (! $fromLines->equals($stored)) {
            $findings->inconsistentAmounts = true;
        }
    }

    /**
     * @param  array<string, array{vat_rate_basis_points: int, vat_rate_code: ?string, vat_treatment: ?string, nav_category_name: ?string, sale: VatAmounts, modifying: VatAmounts, sale_rounding: int, modifying_rounding: int}>  $categories
     */
    private function addLine(
        array &$categories,
        SaleLineData|SaleReturnLineData $line,
        VatAmounts $amounts,
        bool $modifying,
        int $tenantId,
        CarbonImmutable $transactionDate,
        bool $originalSaleFound,
        PreviewFindings $findings,
        PreviewLookups $lookups,
    ): string {
        $transactionDate = BudapestCalendarDay::of($transactionDate);
        $rateCode = $line->vatRateCode;
        $treatment = $line->vatTreatment?->value;
        $rate = $rateCode === null ? null : $lookups->rate($this->vatRates, $rateCode, $transactionDate);
        $identityIsValid = $originalSaleFound
            && $rate !== null
            && $treatment !== null
            && $rate->treatment->value === $treatment
            && $rate->treatment !== VatTreatment::Unclassified
            && $rate->rateBasisPoints === $line->vatRateBasisPoints;

        if (! $identityIsValid) {
            $findings->missingVatIdentity = true;
        }

        $mapping = $identityIsValid
            ? $lookups->mapping($this->vatCategoryMappings, $tenantId, $rate, $transactionDate)
            : null;

        if ($mapping === null) {
            $findings->missingVatMapping = true;
        }

        $navCategoryName = $mapping['nav_category_name'] ?? null;
        $key = implode('|', [
            $rateCode ?? 'legacy',
            $treatment ?? 'legacy',
            (string) $line->vatRateBasisPoints,
            $navCategoryName ?? 'unmapped',
            $mapping['valid_from'] ?? 'unknown-period',
        ]);
        $categories[$key] ??= [
            'vat_rate_basis_points' => $line->vatRateBasisPoints,
            'vat_rate_code' => $rateCode,
            'vat_treatment' => $treatment,
            'nav_category_name' => $navCategoryName,
            'sale' => VatAmounts::zero(),
            'modifying' => VatAmounts::zero(),
            'sale_rounding' => 0,
            'modifying_rounding' => 0,
        ];

        $bucket = $modifying ? 'modifying' : 'sale';
        $categories[$key][$bucket] = $categories[$key][$bucket]->plus($amounts);

        return $key;
    }

    /**
     * @param  array<string, array{vat_rate_basis_points: int, vat_rate_code: ?string, vat_treatment: ?string, nav_category_name: ?string, sale: VatAmounts, modifying: VatAmounts, sale_rounding: int, modifying_rounding: int}>  $categories
     * @param  array<string, int>  $documentKeys
     * @return array<string, array{vat_rate_basis_points: int, vat_rate_code: ?string, vat_treatment: ?string, nav_category_name: ?string, sale: VatAmounts, modifying: VatAmounts, sale_rounding: int, modifying_rounding: int}>
     */
    private function allocateRounding(array $categories, array $documentKeys, bool $modifying, int $difference): array
    {
        if ($difference === 0 || $documentKeys === []) {
            return $categories;
        }

        $keys = array_keys($documentKeys);
        usort($keys, static fn (string $left, string $right): int => [
            $documentKeys[$right],
            $categories[$right]['vat_rate_basis_points'],
            $left,
        ] <=> [
            $documentKeys[$left],
            $categories[$left]['vat_rate_basis_points'],
            $right,
        ]);

        $shrinksCategories = $modifying ? $difference > 0 : $difference < 0;
        $remaining = $difference;

        foreach ($keys as $key) {
            if ($remaining === 0) {
                break;
            }

            $portion = $shrinksCategories
                ? (int) (($remaining <=> 0) * min(abs($remaining), max(0, $documentKeys[$key])))
                : $remaining;

            $categories[$key] = $this->withRounding($categories[$key], $modifying, $portion);
            $remaining -= $portion;
        }

        if ($remaining !== 0) {
            $categories[$keys[0]] = $this->withRounding($categories[$keys[0]], $modifying, $remaining);
        }

        return $categories;
    }

    /**
     * @param  array{vat_rate_basis_points: int, vat_rate_code: ?string, vat_treatment: ?string, nav_category_name: ?string, sale: VatAmounts, modifying: VatAmounts, sale_rounding: int, modifying_rounding: int}  $category
     * @return array{vat_rate_basis_points: int, vat_rate_code: ?string, vat_treatment: ?string, nav_category_name: ?string, sale: VatAmounts, modifying: VatAmounts, sale_rounding: int, modifying_rounding: int}
     */
    private function withRounding(array $category, bool $modifying, int $amount): array
    {
        if ($modifying) {
            $category['modifying_rounding'] += $amount;
        } else {
            $category['sale_rounding'] += $amount;
        }

        return $category;
    }

    /**
     * @return list<string>
     */
    private function blockingRequirements(bool $hasDocuments, PreviewFindings $findings): array
    {
        if (! $hasDocuments) {
            return [];
        }

        $requirements = [];

        if ($findings->missingSaleSerial || $findings->unusableSerialRange) {
            $requirements[] = 'receipt_serial_mapping';
        }

        if ($findings->missingModifyingSerial) {
            $requirements[] = 'modifying_document_serials';
        }

        if ($findings->missingVatIdentity) {
            $requirements[] = 'legacy_vat_identity';
        }

        if ($findings->missingVatMapping) {
            $requirements[] = 'nav_vat_category_mapping';
        }

        if ($findings->inconsistentAmounts) {
            $requirements[] = 'amount_inconsistency';
        }

        return $requirements;
    }
}
