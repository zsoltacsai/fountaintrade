<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsWooCommerce;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\RemoteOrder;
use FountainTrade\Channels\Contracts\RemoteOrderLine;
use FountainTrade\Core\Contracts\Money\Currency;
use Throwable;

final readonly class OrderMapper
{
    private const int MAX_LINES = 500;

    private const array BUYER_FIELDS = ['first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone'];

    /**
     * @param  array<mixed>  $data
     *
     * @throws ConnectorFailure
     */
    public function map(array $data): RemoteOrder
    {
        try {
            return $this->build($data);
        } catch (ConnectorFailure $failure) {
            throw $failure;
        } catch (Throwable) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }
    }

    /**
     * @param  array<mixed>  $data
     */
    private function build(array $data): RemoteOrder
    {
        $id = $data['id'] ?? null;
        $currency = $data['currency'] ?? null;

        if (! is_int($id) || $id < 1 || ! is_string($currency) || ! is_string($data['status'] ?? null)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $digits = Currency::of(strtoupper($currency))->fractionDigits;
        $rates = $this->rates($data['tax_lines'] ?? []);
        $lines = [];

        foreach (array_slice($this->rows($data['line_items'] ?? []), 0, self::MAX_LINES) as $row) {
            $variation = (int) ($row['variation_id'] ?? 0);
            $lines[] = $this->line('line-'.(int) $row['id'], 'product', (string) ($variation > 0 ? $variation : (int) $row['product_id']), $row, (string) ($row['name'] ?? ''), $this->text($row['sku'] ?? null), (string) ($row['quantity'] ?? '0'), $digits, $rates);
        }

        foreach (array_slice($this->rows($data['fee_lines'] ?? []), 0, self::MAX_LINES) as $row) {
            $lines[] = $this->line('fee-'.(int) $row['id'], 'fee', '', $row, (string) ($row['name'] ?? ''), null, '1', $digits, $rates);
        }

        $total = $this->minor($data['total'] ?? '0', $digits);
        $totalTax = $this->minor($data['total_tax'] ?? '0', $digits);

        return new RemoteOrder(
            externalId: (string) $id,
            number: (string) ($data['number'] ?? $id),
            externalStatus: $data['status'],
            currencyCode: strtoupper($currency),
            netTotalMinor: $total - $totalTax,
            taxTotalMinor: $totalTax,
            grossTotalMinor: $total,
            shippingGrossMinor: $this->minor($data['shipping_total'] ?? '0', $digits) + $this->minor($data['shipping_tax'] ?? '0', $digits),
            discountGrossMinor: $this->minor($data['discount_total'] ?? '0', $digits) + $this->minor($data['discount_tax'] ?? '0', $digits),
            pricesIncludeTax: (bool) ($data['prices_include_tax'] ?? false),
            placedAt: $this->date($data['date_created_gmt'] ?? null) ?? throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse),
            modifiedAt: $this->date($data['date_modified_gmt'] ?? null) ?? throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse),
            lines: $lines,
            buyer: $this->buyer($data),
            buyerNote: $this->text($data['customer_note'] ?? null),
            paymentMethodTitle: $this->text($data['payment_method_title'] ?? null),
            paidAt: $this->date($data['date_paid_gmt'] ?? null),
        );
    }

    /**
     * @param  array<mixed>  $row
     * @param  array<int, int>  $rates
     */
    private function line(string $lineId, string $kind, string $productId, array $row, string $name, ?string $sku, string $quantity, int $digits, array $rates): RemoteOrderLine
    {
        $net = $this->minor($row['total'] ?? '0', $digits);
        $tax = $this->minor($row['total_tax'] ?? '0', $digits);
        $qty = $this->quantity($quantity);
        $unitNet = $qty->isPositive() ? BigDecimal::of($net)->dividedBy($qty, 0, RoundingMode::HalfUp)->toInt() : 0;
        $unitGross = $qty->isPositive() ? BigDecimal::of($net + $tax)->dividedBy($qty, 0, RoundingMode::HalfUp)->toInt() : 0;

        return new RemoteOrderLine($lineId, $kind, $productId, $sku, $name, (string) $qty, $unitNet, $unitGross, $this->rate($row, $tax, $rates), $net, $tax, $net + $tax);
    }

    private function quantity(string $quantity): BigDecimal
    {
        if (preg_match('/^(?:0|[1-9]\d{0,6})(?:\.\d{1,3})?$/', $quantity) !== 1) {
            return BigDecimal::zero();
        }

        $value = BigDecimal::of($quantity);

        return $value->isPositive() && $value->isLessThanOrEqualTo(1000000) ? $value : BigDecimal::zero();
    }

    /**
     * @param  array<mixed>  $row
     * @param  array<int, int>  $rates
     */
    private function rate(array $row, int $tax, array $rates): ?int
    {
        if ($tax === 0) {
            return 0;
        }

        $taxes = is_array($row['taxes'] ?? null) ? array_values(array_filter($row['taxes'], static fn (mixed $entry): bool => is_array($entry) && (string) ($entry['total'] ?? '') !== '' && (string) $entry['total'] !== '0')) : [];

        if (count($taxes) !== 1 || ! is_int($taxes[0]['id'] ?? null)) {
            return null;
        }

        return $rates[$taxes[0]['id']] ?? null;
    }

    /**
     * @return array<int, int>
     */
    private function rates(mixed $taxLines): array
    {
        $rates = [];

        foreach ($this->rows($taxLines) as $row) {
            if (is_int($row['rate_id'] ?? null) && is_numeric($row['rate_percent'] ?? null)) {
                $rates[$row['rate_id']] = BigDecimal::of((string) $row['rate_percent'])->multipliedBy(100)->toScale(0, RoundingMode::HalfUp)->toInt();
            }
        }

        return $rates;
    }

    /**
     * @return list<array<mixed>>
     */
    private function rows(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, static fn (mixed $row): bool => is_array($row) && is_int($row['id'] ?? null))) : [];
    }

    /**
     * @param  array<mixed>  $data
     * @return array<string, string>
     */
    private function buyer(array $data): array
    {
        $buyer = [];

        foreach (['billing', 'shipping'] as $block) {
            $source = is_array($data[$block] ?? null) ? $data[$block] : [];

            foreach (self::BUYER_FIELDS as $field) {
                $value = $this->text($source[$field] ?? null);

                if ($value !== null && $value !== '') {
                    $buyer[$block.'_'.$field] = $value;
                }
            }
        }

        return $buyer;
    }

    private function minor(mixed $value, int $digits): int
    {
        if (! is_string($value) && ! is_int($value)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        try {
            $text = (string) $value;

            if ($text === '') {
                return 0;
            }

            return BigDecimal::of($text)->multipliedBy(BigDecimal::of(10)->power(max(0, $digits)))->toScale(0, RoundingMode::HalfUp)->toInt();
        } catch (MathException) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value, 'UTC') : null;
    }

    private function text(mixed $value): ?string
    {
        return is_string($value) || is_int($value) ? (string) $value : null;
    }
}
