<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Pos\Contracts\ReturnDirectory;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\ReceiptData\Contracts\ReceiptDataPreview;
use FountainTrade\ReceiptData\Contracts\ReceiptDataPreviewUnavailable;

final readonly class BuildReceiptDataPreview
{
    public function __construct(
        private SaleDirectory $sales,
        private ReturnDirectory $returns,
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

        foreach ($sales as $sale) {
            foreach ($sale->lines as $line) {
                $rate = $line->vatRateBasisPoints;
                $categories[$rate] ??= ['vat_rate_basis_points' => $rate, 'sale_gross_minor' => 0, 'modifying_gross_minor' => 0];
                $categories[$rate]['sale_gross_minor'] += $line->grossTotal;
            }
        }

        foreach ($returns as $return) {
            foreach ($return->lines as $line) {
                $rate = $line->vatRateBasisPoints;
                $categories[$rate] ??= ['vat_rate_basis_points' => $rate, 'sale_gross_minor' => 0, 'modifying_gross_minor' => 0];
                $categories[$rate]['modifying_gross_minor'] -= $line->grossTotal;
            }
        }

        ksort($categories, SORT_NUMERIC);
        $vatCategories = [];
        $totalGross = 0;

        foreach ($categories as $category) {
            $category['total_gross_minor'] = $category['sale_gross_minor'] + $category['modifying_gross_minor'];
            $totalGross += $category['total_gross_minor'];
            $vatCategories[] = $category;
        }

        return new ReceiptDataPreview(
            applicableDate: $applicableDate,
            currencyCode: 'HUF',
            saleDocumentCount: count($sales),
            modifyingDocumentCount: count($returns),
            totalGrossMinor: $totalGross,
            vatCategories: $vatCategories,
            blockingRequirements: $sales === [] && $returns === [] ? [] : [
                'receipt_serial_mapping',
                'nav_vat_category_mapping',
                'modifying_document_serials',
                'issuing_software_registration',
            ],
        );
    }
}
