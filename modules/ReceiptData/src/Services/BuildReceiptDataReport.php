<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use Carbon\CarbonImmutable;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use FountainTrade\ReceiptData\Contracts\ReceiptDataPreviewUnavailable;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionBlocked;

final readonly class BuildReceiptDataReport
{
    private const int MAX_CATEGORY_MINOR = 999_999_999;

    private const int MAX_DOCUMENT_COUNT = 9_999_999;

    public function __construct(private BuildReceiptDataPreview $preview) {}

    /**
     * @throws ReceiptSubmissionBlocked
     * @throws ReceiptDataPreviewUnavailable
     */
    public function forDate(CarbonImmutable $date, bool $allowOpenDay = false): ReceiptDataReport
    {
        $environment = NavReceiptEndpoint::environment();
        $allowOpenDay = $allowOpenDay && $environment === NavEnvironment::Sandbox;
        $preview = $this->preview->forDate($date);
        $requirements = $preview->blockingRequirements;
        $today = CarbonImmutable::now('Europe/Budapest')->startOfDay();

        if ($preview->applicableDate->greaterThan($today)) {
            $requirements[] = 'future_date';
        } elseif (! $allowOpenDay && $preview->applicableDate->equalTo($today)) {
            $requirements[] = 'day_not_closed';
        }

        if ($environment === NavEnvironment::Production && ! PosCashRounding::confirmed()) {
            $requirements[] = 'pos_cash_rounding_missing';
        }

        if ($preview->saleDocumentCount === 0 && $preview->modifyingDocumentCount === 0) {
            $requirements[] = 'nothing_to_report';
        }

        if ($preview->saleDocumentCount > self::MAX_DOCUMENT_COUNT || $preview->modifyingDocumentCount > self::MAX_DOCUMENT_COUNT) {
            $requirements[] = 'document_count_out_of_range';
        }

        $merged = [];

        foreach ($preview->vatCategories as $row) {
            $name = $row['nav_category_name'];

            if ($name === null) {
                $requirements[] = 'nav_vat_category_mapping';

                continue;
            }

            if (preg_match('/\A[A-Za-z0-9áéíóöőúüűÁÉÍÓÖŐÚÜŰ% ]{1,50}\z/u', $name) !== 1) {
                $requirements[] = 'invalid_category_name';

                continue;
            }

            $merged[$name] ??= ['vat' => $name, 'sale_minor' => 0, 'modifying_minor' => 0];
            $merged[$name]['sale_minor'] += $row['sale_settled_minor'];
            $merged[$name]['modifying_minor'] += $row['modifying_settled_minor'];
        }

        $categories = array_values($merged);
        $total = 0;

        foreach ($categories as $category) {
            if ($category['sale_minor'] < 0) {
                $requirements[] = 'negative_sale_document';
            }

            if (abs($category['sale_minor']) > self::MAX_CATEGORY_MINOR || abs($category['modifying_minor']) > self::MAX_CATEGORY_MINOR) {
                $requirements[] = 'amount_out_of_range';
            }

            $total += $category['sale_minor'] + $category['modifying_minor'];
        }

        if ($total !== $preview->totalSettledMinor && $requirements === []) {
            $requirements[] = 'total_mismatch';
        }

        if ($preview->startSerialNumber === null && $requirements === []) {
            $requirements[] = 'receipt_serial_mapping';
        }

        if ($requirements !== []) {
            throw ReceiptSubmissionBlocked::because($requirements);
        }

        return new ReceiptDataReport(
            $preview->applicableDate,
            $preview->currencyCode,
            (string) $preview->startSerialNumber,
            $categories,
            $total,
            $preview->saleDocumentCount,
            $preview->modifyingDocumentCount,
            $environment,
        );
    }
}
