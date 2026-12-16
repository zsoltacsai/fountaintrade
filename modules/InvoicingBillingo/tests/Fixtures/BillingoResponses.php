<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Tests\Fixtures;

use FountainTrade\Invoicing\Contracts\InvoiceData;

final class BillingoResponses
{
    /**
     * @return array<string, mixed>
     */
    public static function invoice(int $id = 144407080, string $number = '2026-3', bool $cancelled = false, string $date = '2026-12-11'): array
    {
        return [
            'id' => $id,
            'invoice_number' => $number,
            'type' => 'invoice',
            'correction_type' => 'invoice',
            'cancelled' => $cancelled,
            'block_id' => 351961,
            'payment_status' => $cancelled ? 'none' : 'outstanding',
            'payment_method' => 'wire_transfer',
            'gross_total' => 4778,
            'currency' => 'HUF',
            'conversion_rate' => 1,
            'invoice_date' => $date,
            'fulfillment_date' => $date,
            'due_date' => '2026-12-19',
            'paid_date' => null,
            'organization' => ['name' => 'Test Seller', 'tax_number' => '00000000-0-00'],
            'partner' => ['id' => 1970704717, 'name' => 'Test Partner Kft.'],
            'document_partner' => ['name' => 'Test Partner Kft.'],
            'electronic' => false,
            'comment' => 'API trial measurement (test)',
            'tags' => [],
            'notification_status' => 'none',
            'language' => 'hu',
            'items' => self::items(1),
            'summary' => self::summary(1),
            'settings' => ['should_send_email' => false],
            'related_documents' => [],
            'online_szamla_status' => 'processing',
            'kobak_receipt_status' => null,
            'kobak_receipt_message' => null,
            'discount' => null,
            'recurring_id' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $overrides
     * @param  array<string, string>  $vatCodes
     * @return array<string, mixed>
     */
    public static function matching(InvoiceData $invoice, array $document, array $overrides = [], array $vatCodes = ['HU_STANDARD' => '27%']): array
    {
        $items = [];
        $rates = [];

        foreach ($invoice->lines as $line) {
            $code = $vatCodes[$line->vatRateCode ?? ''] ?? '27%';
            $items[] = [
                'name' => $line->description,
                'quantity' => (float) $line->quantity,
                'unit' => $line->unit,
                'net_unit_amount' => $line->unitPriceNet,
                'net_amount' => $line->netTotal,
                'vat' => $code,
                'vat_amount' => $line->vatTotal,
                'gross_amount' => $line->grossTotal,
            ];
            $current = $rates[$code] ?? [0, 0, 0];
            $rates[$code] = [$current[0] + $line->netTotal, $current[1] + $line->vatTotal, $current[2] + $line->grossTotal];
        }

        $summaryRates = [];

        foreach ($rates as $code => [$net, $vat, $gross]) {
            $summaryRates[] = ['vat_name' => $code, 'vat_rate_net_amount' => $net, 'vat_rate_vat_amount_local' => $vat, 'vat_rate_gross_amount' => $gross];
        }

        return [
            ...$document,
            'gross_total' => $invoice->grossTotal,
            'items' => $items,
            'summary' => [
                'net_amount_local' => $invoice->netTotal,
                'vat_amount_local' => $invoice->vatTotal,
                'gross_amount_local' => $invoice->grossTotal,
                'vat_rate_summary' => $summaryRates,
            ],
            ...$overrides,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function cancellation(int $id = 144407302, string $number = '2026-6', int $originalId = 144407080, string $originalNumber = '2026-3', string $date = '2026-12-11'): array
    {
        return [
            'type' => 'cancellation',
            'correction_type' => 'cancellation',
            'cancelled' => false,
            'payment_status' => 'none',
            'gross_total' => -4778,
            'items' => self::items(-1),
            'summary' => self::summary(-1),
            'related_documents' => [['id' => $originalId, 'invoice_number' => $originalNumber]],
        ] + self::invoice($id, $number, false, $date);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<string, mixed>
     */
    public static function page(array $data, int $currentPage = 1, int $lastPage = 1): array
    {
        return [
            'total' => count($data),
            'per_page' => 100,
            'current_page' => $currentPage,
            'last_page' => $lastPage,
            'prev_page_url' => null,
            'next_page_url' => null,
            'data' => $data,
        ];
    }

    /**
     * @return array{error: array{message: string}}
     */
    public static function error(string $message): array
    {
        return ['error' => ['message' => $message]];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function items(int $sign): array
    {
        return [
            ['name' => 'Test A', 'quantity' => 3, 'unit' => 'db', 'net_unit_amount' => 333, 'net_amount' => $sign * 999, 'vat' => '27%', 'vat_amount' => $sign * 269.73, 'gross_amount' => $sign * 1268.73],
            ['name' => 'Test B', 'quantity' => 2.5, 'unit' => 'db', 'net_unit_amount' => 17, 'net_amount' => $sign * 42.5, 'vat' => '5%', 'vat_amount' => $sign * 2.13, 'gross_amount' => $sign * 44.63],
            ['name' => 'Test C', 'quantity' => 1, 'unit' => 'db', 'net_unit_amount' => 1999, 'net_amount' => $sign * 1999, 'vat' => '18%', 'vat_amount' => $sign * 359.82, 'gross_amount' => $sign * 2358.82],
            ['name' => 'Test D', 'quantity' => 0.333, 'unit' => 'db', 'net_unit_amount' => 250, 'net_amount' => $sign * 83.25, 'vat' => '27%', 'vat_amount' => $sign * 22.48, 'gross_amount' => $sign * 105.73],
            ['name' => 'Test E', 'quantity' => 1, 'unit' => 'db', 'net_unit_amount' => 1000, 'net_amount' => $sign * 1000, 'vat' => 'AAM', 'vat_amount' => 0, 'gross_amount' => $sign * 1000],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function summary(int $sign): array
    {
        return [
            'net_amount' => $sign * 4124,
            'net_amount_local' => $sign * 4124,
            'gross_amount_local' => $sign * 4778,
            'vat_amount' => $sign * 654,
            'vat_amount_local' => $sign * 654,
            'vat_rate_summary' => [
                ['vat_name' => '27%', 'vat_percentage' => 0.27, 'vat_rate_net_amount' => $sign * 1082, 'vat_rate_vat_amount' => $sign * 292, 'vat_rate_vat_amount_local' => $sign * 292, 'vat_rate_gross_amount' => $sign * 1374],
                ['vat_name' => '5%', 'vat_percentage' => 0.05, 'vat_rate_net_amount' => $sign * 43, 'vat_rate_vat_amount' => $sign * 2, 'vat_rate_vat_amount_local' => $sign * 2, 'vat_rate_gross_amount' => $sign * 45],
                ['vat_name' => '18%', 'vat_percentage' => 0.18, 'vat_rate_net_amount' => $sign * 1999, 'vat_rate_vat_amount' => $sign * 360, 'vat_rate_vat_amount_local' => $sign * 360, 'vat_rate_gross_amount' => $sign * 2359],
                ['vat_name' => 'AAM', 'vat_percentage' => 0, 'vat_rate_net_amount' => $sign * 1000, 'vat_rate_vat_amount' => 0, 'vat_rate_vat_amount_local' => 0, 'vat_rate_gross_amount' => $sign * 1000],
            ],
        ];
    }
}
