<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Pdf;

use FountainTrade\Core\Contracts\I18n\IntlFormatter;
use FountainTrade\InvoicingOwn\Branding\BrandingManager;

final readonly class DocumentHtml
{
    private const array LOCALES = ['hu', 'en'];

    private const array FIELD_KEYS = [
        'buyer.name' => 'invoicing-own::pdf.fields.buyer_name',
        'buyer.tax_number' => 'invoicing-own::pdf.fields.buyer_tax_number',
        'buyer.eu_vat_number' => 'invoicing-own::pdf.fields.buyer_eu_vat_number',
        'buyer.taxpayer_status' => 'invoicing-own::pdf.fields.buyer_taxpayer_status',
        'buyer.country' => 'invoicing-own::pdf.fields.buyer_country',
        'buyer.postal_code' => 'invoicing-own::pdf.fields.buyer_postal_code',
        'buyer.city' => 'invoicing-own::pdf.fields.buyer_city',
        'buyer.state' => 'invoicing-own::pdf.fields.buyer_state',
        'buyer.address_line' => 'invoicing-own::pdf.fields.buyer_address_line',
        'buyer.street' => 'invoicing-own::pdf.fields.buyer_street',
        'buyer.house_number' => 'invoicing-own::pdf.fields.buyer_house_number',
        'payment_method' => 'invoicing-own::pdf.fields.payment_method',
        'dates.fulfillment' => 'invoicing-own::pdf.fields.dates_fulfillment',
        'dates.due' => 'invoicing-own::pdf.fields.dates_due',
        'language' => 'invoicing-own::pdf.fields.language',
        'note' => 'invoicing-own::pdf.fields.note',
        'cash_accounting' => 'invoicing-own::pdf.fields.cash_accounting',
    ];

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
        $taxCurrencyBlock = (array) ($payload['tax_currency'] ?? []);
        $taxCurrency = isset($taxCurrencyBlock['code']) && is_string($taxCurrencyBlock['code']) ? $taxCurrencyBlock['code'] : null;
        $taxMoney = fn (mixed $minor): string => $this->intl->formatCurrencyMinor((int) $minor, (string) $taxCurrency, $locale);
        $seller = (array) ($payload['seller'] ?? []);
        $buyer = (array) ($payload['buyer'] ?? []);
        $dates = (array) ($payload['dates'] ?? []);
        $document = (array) ($payload['document'] ?? []);
        $totals = (array) ($payload['totals'] ?? []);
        $branding = (array) ($payload['branding'] ?? []);
        $namedTaxes = array_key_exists('tax_name', (array) ($payload['template']['label_keys'] ?? []));

        return view('invoicing-own::pdf.document', [
            'locale' => $locale,
            'labels' => $labels,
            'heading' => $this->heading($payload, $labels),
            'correction' => $this->correction($payload, $labels, $locale, $money),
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
                'address' => $this->sellerAddress($seller),
                'tax_number' => $this->nullableString($seller['taxNumber'] ?? null),
                'eu_vat_number' => $this->nullableString($seller['euVatNumber'] ?? null),
                'bank_account' => $this->nullableString($seller['bankAccount'] ?? null),
                'iban' => $this->nullableString($seller['iban'] ?? null),
                'swift' => $this->nullableString($seller['swift'] ?? null),
            ],
            'buyer' => [
                'name' => (string) ($buyer['name'] ?? ''),
                'address' => $this->buyerAddress($buyer),
                'tax_number' => $this->nullableString($buyer['tax_number'] ?? null),
                'eu_vat_number' => $this->nullableString($buyer['eu_vat_number'] ?? null),
            ],
            'lines' => $this->lines($payload, $locale, $money),
            'summaryRateLabel' => $namedTaxes ? $labels['tax_name'] : $labels['vat_rate'],
            'summary' => array_map(fn (array $row): array => [
                'vat_rate' => $this->summaryRate($row, $namedTaxes, $locale),
                'net' => $money($row['net'] ?? 0),
                'vat' => $money($row['tax'] ?? 0),
                'gross' => $money($row['gross'] ?? 0),
                'vat_tax_currency' => isset($row['tax_tax_currency']) ? $taxMoney($row['tax_tax_currency']) : null,
            ], array_values(array_filter((array) ($payload['vat_summary'] ?? []), is_array(...)))),
            'exchangeRate' => $this->exchangeRate($payload, $currency, $locale),
            'taxCurrency' => $taxCurrency,
            'taxTotal' => $taxCurrency === null ? null : $taxMoney($taxCurrencyBlock['tax_total'] ?? 0),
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
            : trim($this->heading($payload, $labels).' '.(string) ($payload['document']['number'] ?? ''));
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
            'tax_name' => '',
            'total' => (string) trans('invoicing-own::pdf.labels.total', [], $locale),
            'note' => (string) trans('invoicing-own::pdf.labels.note', [], $locale),
            'page' => (string) trans('invoicing-own::pdf.labels.page', [], $locale),
            'preview_watermark' => (string) trans('invoicing-own::pdf.labels.preview_watermark', [], $locale),
            'appearance_electronic' => (string) trans('invoicing-own::pdf.labels.appearance_electronic', [], $locale),
            'appearance_paper' => (string) trans('invoicing-own::pdf.labels.appearance_paper', [], $locale),
            'title_storno' => (string) trans('invoicing-own::pdf.labels.title_storno', [], $locale),
            'title_modification' => (string) trans('invoicing-own::pdf.labels.title_modification', [], $locale),
            'original_document' => (string) trans('invoicing-own::pdf.labels.original_document', [], $locale),
            'previous_document' => (string) trans('invoicing-own::pdf.labels.previous_document', [], $locale),
            'modification_index' => (string) trans('invoicing-own::pdf.labels.modification_index', [], $locale),
            'changes' => (string) trans('invoicing-own::pdf.labels.changes', [], $locale),
            'changed_field' => (string) trans('invoicing-own::pdf.labels.changed_field', [], $locale),
            'before' => (string) trans('invoicing-own::pdf.labels.before', [], $locale),
            'after' => (string) trans('invoicing-own::pdf.labels.after', [], $locale),
            'line' => (string) trans('invoicing-own::pdf.labels.line', [], $locale),
            'change_added' => (string) trans('invoicing-own::pdf.labels.change_added', [], $locale),
            'change_removed' => (string) trans('invoicing-own::pdf.labels.change_removed', [], $locale),
            'change_modified' => (string) trans('invoicing-own::pdf.labels.change_modified', [], $locale),
            'difference' => (string) trans('invoicing-own::pdf.labels.difference', [], $locale),
            'exchange_rate' => (string) trans('invoicing-own::pdf.labels.exchange_rate', [], $locale),
            'vat_in_tax_currency' => (string) trans('invoicing-own::pdf.labels.vat_in_tax_currency', [], $locale),
            'vat_total_in_tax_currency' => (string) trans('invoicing-own::pdf.labels.vat_total_in_tax_currency', [], $locale),
        ];

        foreach ((array) ($payload['template']['label_keys'] ?? []) as $name => $key) {
            if (is_string($name) && is_string($key) && array_key_exists($name, $labels)) {
                $labels[$name] = (string) trans($key, [], $locale);
            }
        }

        return $labels;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $labels
     */
    private function heading(array $payload, array $labels): string
    {
        return match ($payload['type'] ?? null) {
            'storno' => $labels['title_storno'],
            'modification' => $labels['title_modification'],
            default => $labels['title'],
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $labels
     * @param  callable(mixed): string  $money
     * @return array<string, mixed>|null
     */
    private function correction(array $payload, array $labels, string $locale, callable $money): ?array
    {
        $block = $payload['correction'] ?? null;

        if (! is_array($block)) {
            return null;
        }

        $changes = is_array($block['changes'] ?? null) ? $block['changes'] : null;

        return [
            'index' => (string) ($block['modification_index'] ?? ''),
            'original' => $this->reference($block['original'] ?? null),
            'previous' => $this->reference($block['previous'] ?? null),
            'header' => $changes === null ? [] : $this->headerChanges((array) ($changes['header'] ?? []), $locale),
            'lines' => $changes === null ? [] : $this->lineChanges((array) ($changes['lines'] ?? []), $labels, $money),
            'totals' => $changes === null ? null : [
                'net' => $money($changes['totals']['net'] ?? 0),
                'vat' => $money($changes['totals']['tax'] ?? 0),
                'gross' => $money($changes['totals']['gross'] ?? 0),
            ],
        ];
    }

    /**
     * @return array{number: string, date: string}|null
     */
    private function reference(mixed $reference): ?array
    {
        if (! is_array($reference)) {
            return null;
        }

        return ['number' => (string) ($reference['document_number'] ?? ''), 'date' => (string) ($reference['invoice_date'] ?? '')];
    }

    /**
     * @param  array<array-key, mixed>  $header
     * @return list<array{field: string, before: string, after: string}>
     */
    private function headerChanges(array $header, string $locale): array
    {
        $rows = [];

        foreach ($header as $path => $change) {
            if (! is_string($path) || ! is_array($change) || ! isset(self::FIELD_KEYS[$path])) {
                continue;
            }

            $rows[] = [
                'field' => (string) trans(self::FIELD_KEYS[$path], [], $locale),
                'before' => $this->changeValue($change['before'] ?? null, $locale),
                'after' => $this->changeValue($change['after'] ?? null, $locale),
            ];
        }

        return $rows;
    }

    /**
     * @param  array<array-key, mixed>  $lines
     * @param  array<string, string>  $labels
     * @param  callable(mixed): string  $money
     * @return list<array{index: string, change: string, before: string, after: string}>
     */
    private function lineChanges(array $lines, array $labels, callable $money): array
    {
        $rows = [];

        foreach ($lines as $change) {
            if (! is_array($change)) {
                continue;
            }

            $kind = (string) ($change['change'] ?? '');
            $rows[] = [
                'index' => (string) ($change['index'] ?? ''),
                'change' => $labels['change_'.$kind] ?? $kind,
                'before' => is_array($change['before'] ?? null) ? $this->lineSummary($change['before'], $labels, $money) : '',
                'after' => is_array($change['after'] ?? null) ? $this->lineSummary($change['after'], $labels, $money) : '',
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, string>  $labels
     * @param  callable(mixed): string  $money
     */
    private function lineSummary(array $line, array $labels, callable $money): string
    {
        return sprintf(
            '%s – %s %s × %s; %s: %s, %s: %s, %s: %s',
            (string) ($line['description'] ?? ''),
            (string) ($line['quantity'] ?? ''),
            (string) ($line['unit'] ?? ''),
            $money($line['unit_price_net'] ?? 0),
            $labels['net'],
            $money($line['net'] ?? 0),
            $labels['vat'],
            $money($line['tax'] ?? 0),
            $labels['gross'],
            $money($line['gross'] ?? 0),
        );
    }

    private function changeValue(mixed $value, string $locale): string
    {
        return match (true) {
            $value === null || $value === '' => '–',
            $value === true => (string) trans('invoicing-own::pdf.yes', [], $locale),
            $value === false => (string) trans('invoicing-own::pdf.no', [], $locale),
            is_scalar($value) => (string) $value,
            default => '',
        };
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

    /**
     * @param  array<string, mixed>  $payload
     */
    private function exchangeRate(array $payload, string $currency, string $locale): ?string
    {
        $block = $payload['exchange_rate'] ?? null;
        $taxCurrency = $payload['tax_currency']['code'] ?? null;

        if (! is_array($block) || ! is_string($taxCurrency)) {
            return null;
        }

        $source = (string) ($block['source'] ?? '');
        $name = str_starts_with($source, 'manual:') ? substr($source, 7) : strtoupper($source);
        $rate = $this->intl->formatNumber((float) ($block['rate'] ?? 0), $locale, 2, 6);

        return sprintf('1 %s = %s %s (%s, %s)', $currency, $rate, $taxCurrency, $name, (string) ($block['date'] ?? ''));
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    private function summaryRate(array $row, bool $namedTaxes, string $locale): string
    {
        $rate = $this->rate((int) ($row['vat_rate_bp'] ?? 0), $locale);
        $code = $row['vat_rate_code'] ?? null;

        if (! $namedTaxes || ! is_string($code) || $code === '') {
            return $rate;
        }

        return ucfirst(str_replace(['_', '-'], ' ', $code)).' '.$rate;
    }

    /**
     * @param  array<array-key, mixed>  $buyer
     */
    private function buyerAddress(array $buyer): string
    {
        $state = $this->nullableString($buyer['state'] ?? null);

        if ($state === null && ! $this->postalCodeAfterCity($buyer['country'] ?? null)) {
            return $this->address([$buyer['postal_code'] ?? null, $buyer['city'] ?? null, $buyer['address_line'] ?? null, $buyer['street'] ?? null, $buyer['house_number'] ?? null]);
        }

        return implode(', ', array_filter([
            $this->address([$buyer['address_line'] ?? null, $buyer['street'] ?? null, $buyer['house_number'] ?? null]),
            $this->address([$buyer['city'] ?? null]),
            $this->address([$state, $buyer['postal_code'] ?? null]),
        ], static fn (string $part): bool => $part !== ''));
    }

    /**
     * @param  array<array-key, mixed>  $seller
     */
    private function sellerAddress(array $seller): string
    {
        $state = $this->nullableString($seller['state'] ?? null);
        $street = [$seller['houseNumber'] ?? null, $seller['streetName'] ?? null, $seller['streetType'] ?? null];

        if ($state === null && ! $this->postalCodeAfterCity($seller['countryCode'] ?? null)) {
            return $this->address([$seller['postalCode'] ?? null, $seller['city'] ?? null, $seller['streetName'] ?? null, $seller['streetType'] ?? null, $seller['houseNumber'] ?? null]);
        }

        return implode(', ', array_filter([
            $this->address($street),
            $this->address([$seller['city'] ?? null]),
            $this->address([$state, $seller['postalCode'] ?? null]),
        ], static fn (string $part): bool => $part !== ''));
    }

    private function postalCodeAfterCity(mixed $country): bool
    {
        return $country === 'GB';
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
