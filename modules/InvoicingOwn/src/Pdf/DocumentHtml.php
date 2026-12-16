<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Pdf;

use FountainTrade\Core\Contracts\I18n\IntlFormatter;
use FountainTrade\InvoicingOwn\Branding\BrandingManager;

final readonly class DocumentHtml
{
    private const array LOCALES = ['hu', 'en'];

    public function __construct(
        private IntlFormatter $intl,
        private BrandingManager $branding,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function render(array $payload, bool $preview): string
    {
        $locale = $this->locale($payload);
        $labels = $this->labels($payload, $locale);
        $currency = (string) ($payload['currency'] ?? 'HUF');
        $money = fn (mixed $minor): string => $this->intl->formatCurrencyMinor((int) $minor, $currency, $locale);
        $seller = (array) ($payload['seller'] ?? []);
        $buyer = (array) ($payload['buyer'] ?? []);
        $dates = (array) ($payload['dates'] ?? []);
        $document = (array) ($payload['document'] ?? []);
        $totals = (array) ($payload['totals'] ?? []);
        $branding = (array) ($payload['branding'] ?? []);

        return view('invoicing-own::pdf.document', [
            'locale' => $locale,
            'labels' => $labels,
            'preview' => $preview,
            'number' => (string) ($document['number'] ?? ''),
            'issueDate' => (string) ($document['invoice_date'] ?? ''),
            'fulfillmentDate' => $this->nullableString($dates['fulfillment'] ?? null),
            'dueDate' => $this->nullableString($dates['due'] ?? null),
            'paymentMethod' => $this->paymentMethod($payload['payment_method'] ?? null, $locale),
            'appearanceLabel' => match ($payload['appearance'] ?? null) {
                'electronic' => $labels['appearance_electronic'],
                'paper' => $labels['appearance_paper'],
                default => null,
            },
            'currency' => $currency,
            'seller' => [
                'name' => (string) ($seller['legalName'] ?? ''),
                'address' => $this->address([$seller['postalCode'] ?? null, $seller['city'] ?? null, $seller['streetName'] ?? null, $seller['streetType'] ?? null, $seller['houseNumber'] ?? null]),
                'tax_number' => $this->nullableString($seller['taxNumber'] ?? null),
                'eu_vat_number' => $this->nullableString($seller['euVatNumber'] ?? null),
                'bank_account' => $this->nullableString($seller['bankAccount'] ?? null),
                'iban' => $this->nullableString($seller['iban'] ?? null),
                'swift' => $this->nullableString($seller['swift'] ?? null),
            ],
            'buyer' => [
                'name' => (string) ($buyer['name'] ?? ''),
                'address' => $this->address([$buyer['postal_code'] ?? null, $buyer['city'] ?? null, $buyer['address_line'] ?? null, $buyer['street'] ?? null, $buyer['house_number'] ?? null]),
                'tax_number' => $this->nullableString($buyer['tax_number'] ?? null),
                'eu_vat_number' => $this->nullableString($buyer['eu_vat_number'] ?? null),
            ],
            'lines' => $this->lines($payload, $locale, $money),
            'summary' => array_map(fn (array $row): array => [
                'vat_rate' => $this->rate((int) ($row['vat_rate_bp'] ?? 0), $locale),
                'net' => $money($row['net'] ?? 0),
                'vat' => $money($row['tax'] ?? 0),
                'gross' => $money($row['gross'] ?? 0),
            ], array_values(array_filter((array) ($payload['vat_summary'] ?? []), is_array(...)))),
            'totals' => ['net' => $money($totals['net'] ?? 0), 'tax' => $money($totals['tax'] ?? 0), 'gross' => $money($totals['gross'] ?? 0)],
            'note' => $this->nullableString($payload['note'] ?? null),
            'legalTexts' => $this->legalTexts($payload, $locale),
            'footerText' => $this->nullableString($branding['footer'] ?? null),
            'logo' => $this->logo($branding['logo_sha256'] ?? null),
        ])->render();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function title(array $payload, bool $preview): string
    {
        $labels = $this->labels($payload, $this->locale($payload));

        return $preview
            ? $labels['preview_watermark']
            : trim($labels['title'].' '.(string) ($payload['document']['number'] ?? ''));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function pageLabel(array $payload): string
    {
        return $this->labels($payload, $this->locale($payload))['page'];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function locale(array $payload): string
    {
        $language = (string) ($payload['language'] ?? 'hu');

        return in_array($language, self::LOCALES, true) ? $language : 'hu';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private function labels(array $payload, string $locale): array
    {
        $labels = [
            'title' => (string) trans('invoicing-own::pdf.labels.title', [], $locale),
            'number' => (string) trans('invoicing-own::pdf.labels.number', [], $locale),
            'issue_date' => (string) trans('invoicing-own::pdf.labels.issue_date', [], $locale),
            'fulfillment_date' => (string) trans('invoicing-own::pdf.labels.fulfillment_date', [], $locale),
            'due_date' => (string) trans('invoicing-own::pdf.labels.due_date', [], $locale),
            'payment_method' => (string) trans('invoicing-own::pdf.labels.payment_method', [], $locale),
            'seller' => (string) trans('invoicing-own::pdf.labels.seller', [], $locale),
            'buyer' => (string) trans('invoicing-own::pdf.labels.buyer', [], $locale),
            'tax_number' => (string) trans('invoicing-own::pdf.labels.tax_number', [], $locale),
            'eu_vat_number' => (string) trans('invoicing-own::pdf.labels.eu_vat_number', [], $locale),
            'bank_account' => (string) trans('invoicing-own::pdf.labels.bank_account', [], $locale),
            'iban' => (string) trans('invoicing-own::pdf.labels.iban', [], $locale),
            'swift' => (string) trans('invoicing-own::pdf.labels.swift', [], $locale),
            'description' => (string) trans('invoicing-own::pdf.labels.description', [], $locale),
            'quantity' => (string) trans('invoicing-own::pdf.labels.quantity', [], $locale),
            'unit' => (string) trans('invoicing-own::pdf.labels.unit', [], $locale),
            'unit_price' => (string) trans('invoicing-own::pdf.labels.unit_price', [], $locale),
            'net' => (string) trans('invoicing-own::pdf.labels.net', [], $locale),
            'vat_rate' => (string) trans('invoicing-own::pdf.labels.vat_rate', [], $locale),
            'vat' => (string) trans('invoicing-own::pdf.labels.vat', [], $locale),
            'gross' => (string) trans('invoicing-own::pdf.labels.gross', [], $locale),
            'vat_summary' => (string) trans('invoicing-own::pdf.labels.vat_summary', [], $locale),
            'total' => (string) trans('invoicing-own::pdf.labels.total', [], $locale),
            'note' => (string) trans('invoicing-own::pdf.labels.note', [], $locale),
            'page' => (string) trans('invoicing-own::pdf.labels.page', [], $locale),
            'preview_watermark' => (string) trans('invoicing-own::pdf.labels.preview_watermark', [], $locale),
            'appearance_electronic' => (string) trans('invoicing-own::pdf.labels.appearance_electronic', [], $locale),
            'appearance_paper' => (string) trans('invoicing-own::pdf.labels.appearance_paper', [], $locale),
        ];

        foreach ((array) ($payload['template']['label_keys'] ?? []) as $name => $key) {
            if (is_string($name) && is_string($key) && array_key_exists($name, $labels)) {
                $labels[$name] = (string) trans($key, [], $locale);
            }
        }

        return $labels;
    }

    private function paymentMethod(mixed $method, string $locale): ?string
    {
        if (! is_string($method) || $method === '') {
            return null;
        }

        return match ($method) {
            'cash' => (string) trans('invoicing-own::pdf.payment.cash', [], $locale),
            'transfer' => (string) trans('invoicing-own::pdf.payment.transfer', [], $locale),
            'card' => (string) trans('invoicing-own::pdf.payment.card', [], $locale),
            'other' => (string) trans('invoicing-own::pdf.payment.other', [], $locale),
            default => $method,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  callable(mixed): string  $money
     * @return list<array<string, string>>
     */
    private function lines(array $payload, string $locale, callable $money): array
    {
        $rows = [];
        $index = 0;

        foreach ((array) ($payload['lines'] ?? []) as $line) {
            if (! is_array($line)) {
                continue;
            }

            $index++;
            $rows[] = [
                'index' => (string) $index,
                'description' => (string) ($line['description'] ?? ''),
                'quantity' => $this->quantity($line['quantity'] ?? null, $locale),
                'unit' => (string) ($line['unit'] ?? ''),
                'unit_price' => $money($line['unit_price_net'] ?? 0),
                'net' => $money($line['net'] ?? 0),
                'vat_rate' => $this->rate((int) ($line['vat_rate_bp'] ?? 0), $locale),
                'vat' => $money($line['tax'] ?? 0),
                'gross' => $money($line['gross'] ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<string>
     */
    private function legalTexts(array $payload, string $locale): array
    {
        $texts = [];

        foreach ((array) ($payload['legal_texts'] ?? []) as $text) {
            if (! is_array($text) || ! is_string($text['key'] ?? null)) {
                continue;
            }

            $parameters = array_map(strval(...), array_filter((array) ($text['parameters'] ?? []), is_scalar(...)));
            $line = (string) trans($text['key'], $parameters, $locale);
            $reference = $this->nullableString($text['reference'] ?? null);
            $texts[] = $reference === null ? $line : $line.' ('.$reference.')';
        }

        return $texts;
    }

    private function logo(mixed $sha256): ?string
    {
        if (! is_string($sha256) || $sha256 === '') {
            return null;
        }

        $logo = $this->branding->logo($sha256);

        return $logo === null ? null : 'data:'.$logo->mime.';base64,'.base64_encode($logo->contents);
    }

    private function rate(int $basisPoints, string $locale): string
    {
        return $this->intl->formatNumber($basisPoints / 100, $locale, 0, 2).'%';
    }

    /**
     * @param  list<mixed>  $parts
     */
    private function address(array $parts): string
    {
        return implode(' ', array_filter(array_map(static fn (mixed $part): string => is_string($part) ? trim($part) : '', $parts), static fn (string $part): bool => $part !== ''));
    }

    private function quantity(mixed $value, string $locale): string
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return '';
        }

        if (is_string($value) && preg_match('/^[+-]?\d+(\.\d+)?$/', trim($value)) !== 1) {
            return $value;
        }

        return $this->intl->formatQuantity($value, $locale);
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
