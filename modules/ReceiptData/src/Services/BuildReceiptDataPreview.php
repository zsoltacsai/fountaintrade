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
        $hasMissingVatIdentity = false;
        $hasMissingVatMapping = false;
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);

        foreach ($sales as $sale) {
            foreach ($sale->lines as $line) {
                $this->addLine($categories, $line, $line->grossTotal, $tenantId, $sale->completedAt, true, $hasMissingVatIdentity, $hasMissingVatMapping);
            }
        }

        foreach ($returns as $return) {
            $sale = $this->sales->find($return->saleId);
            $originalDate = $sale->completedAt ?? $applicableDate;

            foreach ($return->lines as $line) {
                $this->addLine($categories, $line, -$line->grossTotal, $tenantId, $originalDate, $sale !== null, $hasMissingVatIdentity, $hasMissingVatMapping);
            }
        }

        $vatCategories = [];
        $totalGross = 0;

        foreach ($categories as $category) {
            $category['total_gross_minor'] = $category['sale_gross_minor'] + $category['modifying_gross_minor'];
            $totalGross += $category['total_gross_minor'];
            $vatCategories[] = $category;
        }

        usort($vatCategories, static function (array $left, array $right): int {
            if ($left['vat_rate_basis_points'] !== $right['vat_rate_basis_points']) {
                return $left['vat_rate_basis_points'] <=> $right['vat_rate_basis_points'];
            }

            return [$left['vat_rate_code'] ?? '', $left['nav_category_name'] ?? '']
                <=> [$right['vat_rate_code'] ?? '', $right['nav_category_name'] ?? ''];
        });

        return new ReceiptDataPreview(
            applicableDate: $applicableDate,
            currencyCode: 'HUF',
            saleDocumentCount: count($sales),
            modifyingDocumentCount: count($returns),
            totalGrossMinor: $totalGross,
            vatCategories: $vatCategories,
            blockingRequirements: $this->blockingRequirements($sales !== [] || $returns !== [], $returns !== [], $hasMissingVatIdentity, $hasMissingVatMapping),
        );
    }

    /**
     * @param  array<string, array{vat_rate_basis_points: int, vat_rate_code: ?string, vat_treatment: ?string, nav_category_name: ?string, sale_gross_minor: int, modifying_gross_minor: int}>  $categories
     */
    private function addLine(
        array &$categories,
        SaleLineData|SaleReturnLineData $line,
        int $amount,
        int $tenantId,
        CarbonImmutable $transactionDate,
        bool $originalSaleFound,
        bool &$hasMissingVatIdentity,
        bool &$hasMissingVatMapping,
    ): void {
        $transactionDate = BudapestCalendarDay::of($transactionDate);
        $rateCode = $line->vatRateCode;
        $treatment = $line->vatTreatment?->value;
        $rate = $rateCode === null ? null : $this->vatRates->find('HU', $rateCode, $transactionDate);
        $identityIsValid = $originalSaleFound
            && $rate !== null
            && $treatment !== null
            && $rate->treatment->value === $treatment
            && $rate->treatment !== VatTreatment::Unclassified
            && $rate->rateBasisPoints === $line->vatRateBasisPoints;

        if (! $identityIsValid) {
            $hasMissingVatIdentity = true;
        }

        $mapping = $identityIsValid
            ? $this->vatCategoryMappings->findForRate($tenantId, $rate, $transactionDate)
            : null;

        if ($mapping === null) {
            $hasMissingVatMapping = true;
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
            'sale_gross_minor' => 0,
            'modifying_gross_minor' => 0,
        ];

        if ($amount >= 0) {
            $categories[$key]['sale_gross_minor'] += $amount;

            return;
        }

        $categories[$key]['modifying_gross_minor'] += $amount;
    }

    /**
     * @return list<string>
     */
    private function blockingRequirements(bool $hasDocuments, bool $hasReturns, bool $hasMissingVatIdentity, bool $hasMissingVatMapping): array
    {
        if (! $hasDocuments) {
            return [];
        }

        $requirements = ['receipt_serial_mapping', 'issuing_software_registration'];

        if ($hasReturns) {
            $requirements[] = 'modifying_document_serials';
        }

        if ($hasMissingVatIdentity) {
            $requirements[] = 'legacy_vat_identity';
        }

        if ($hasMissingVatMapping) {
            $requirements[] = 'nav_vat_category_mapping';
        }

        return $requirements;
    }
}
