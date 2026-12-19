<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsAllegro;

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

final readonly class AllegroOrderMapper
{
    private const int MAX_LINES = 500;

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
        $id = $this->text($data['id'] ?? null);
        $status = $this->text($data['status'] ?? null);
        $summary = $this->block($data['summary'] ?? null);
        $total = $this->block($summary['totalToPay'] ?? null);
        $currency = $this->text($total['currency'] ?? null);

        if ($id === null || $status === null || $currency === null) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $digits = Currency::of($currency)->fractionDigits;
        $lines = [];

        foreach (array_slice($this->rows($data['lineItems'] ?? null), 0, self::MAX_LINES) as $row) {
            $lines[] = $this->line($row, $currency, $digits);
        }

        $delivery = $this->block($data['delivery'] ?? null);
        $shipping = $this->money($this->block($delivery['cost'] ?? null), $currency, $digits);
        $gross = $this->money($total, $currency, $digits);
        $payment = $this->block($data['payment'] ?? null);
        $placed = $this->date($this->block($this->rows($data['lineItems'] ?? null)[0] ?? null)['boughtAt'] ?? null);
        $modified = $this->date($data['updatedAt'] ?? null) ?? $placed ?? CarbonImmutable::now('UTC');

        return new RemoteOrder(
            externalId: $id,
            number: $id,
            externalStatus: $status,
            currencyCode: strtoupper($currency),
            netTotalMinor: $gross,
            taxTotalMinor: 0,
            grossTotalMinor: $gross,
            shippingGrossMinor: $shipping,
            discountGrossMinor: 0,
            pricesIncludeTax: true,
            placedAt: $placed ?? $modified,
            modifiedAt: $modified,
            lines: $lines,
            buyer: $this->buyer($data),
            buyerNote: $this->text($this->block($data['note'] ?? null)['text'] ?? null),
            paymentMethodTitle: $this->text($payment['type'] ?? null),
            paidAt: $this->date($payment['finishedAt'] ?? null),
            revision: $this->text($data['revision'] ?? null),
        );
    }

    /**
     * @param  array<mixed>  $row
     */
    private function line(array $row, string $currency, int $digits): RemoteOrderLine
    {
        $offer = $this->block($row['offer'] ?? null);
        $offerId = $this->text($offer['id'] ?? null);
        $lineId = $this->text($row['id'] ?? null);
        $quantity = $row['quantity'] ?? null;

        if ($offerId === null || $lineId === null || ! is_int($quantity) || $quantity < 1) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        $unit = $this->money($this->block($row['price'] ?? null), $currency, $digits);

        return new RemoteOrderLine(
            externalLineId: $lineId,
            kind: 'product',
            externalProductId: $offerId,
            sku: $this->text($this->block($offer['external'] ?? null)['id'] ?? null),
            name: $this->text($offer['name'] ?? null) ?? '',
            quantity: (string) $quantity,
            unitPriceNetMinor: $unit,
            unitPriceGrossMinor: $unit,
            vatRateBasisPoints: null,
            lineNetMinor: $unit * $quantity,
            lineTaxMinor: 0,
            lineGrossMinor: $unit * $quantity,
        );
    }

    /**
     * @param  array<mixed>  $data
     * @return array<string, string>
     */
    private function buyer(array $data): array
    {
        $buyer = $this->block($data['buyer'] ?? null);
        $address = $this->block($buyer['address'] ?? null);
        $delivery = $this->block($this->block($data['delivery'] ?? null)['address'] ?? null);
        $fields = [
            'billing_first_name' => $buyer['firstName'] ?? null,
            'billing_last_name' => $buyer['lastName'] ?? null,
            'billing_company' => $buyer['companyName'] ?? null,
            'billing_address_1' => $address['street'] ?? null,
            'billing_city' => $address['city'] ?? null,
            'billing_postcode' => $address['postCode'] ?? null,
            'billing_country' => $address['countryCode'] ?? null,
            'billing_email' => $buyer['email'] ?? null,
            'billing_phone' => $buyer['phoneNumber'] ?? null,
            'shipping_first_name' => $delivery['firstName'] ?? null,
            'shipping_last_name' => $delivery['lastName'] ?? null,
            'shipping_company' => $delivery['companyName'] ?? null,
            'shipping_address_1' => $delivery['street'] ?? null,
            'shipping_city' => $delivery['city'] ?? null,
            'shipping_postcode' => $delivery['zipCode'] ?? null,
            'shipping_country' => $delivery['countryCode'] ?? null,
            'shipping_phone' => $delivery['phoneNumber'] ?? null,
        ];
        $clean = [];

        foreach ($fields as $key => $value) {
            $text = $this->text($value);

            if ($text !== null && $text !== '') {
                $clean[$key] = $text;
            }
        }

        return $clean;
    }

    /**
     * @param  array<mixed>  $price
     */
    private function money(array $price, string $currency, int $digits): int
    {
        if ($price === []) {
            return 0;
        }

        $amount = $this->text($price['amount'] ?? null);

        if ($amount === null || strtoupper((string) ($price['currency'] ?? '')) !== strtoupper($currency)) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }

        try {
            return BigDecimal::of($amount)->multipliedBy(BigDecimal::of(10)->power(max(0, $digits)))->toScale(0, RoundingMode::HalfUp)->toInt();
        } catch (MathException) {
            throw ConnectorFailure::of(ConnectorFailureReason::InvalidResponse);
        }
    }

    /**
     * @return array<mixed>
     */
    private function block(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * @return list<array<mixed>>
     */
    private function rows(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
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
