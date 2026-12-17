<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\Exception\MathException;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Math\RoundingMode;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\Order;
use FountainTrade\Channels\Models\OrderLine;
use FountainTrade\Core\Contracts\Money\Currency;
use FountainTrade\Customers\Contracts\CustomerResolver;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Contracts\ExternalCustomer;
use FountainTrade\Customers\Contracts\ExternalCustomerRejected;
use FountainTrade\Invoicing\Contracts\ExternalDraftInvoices;
use FountainTrade\Invoicing\Contracts\ExternalDraftRejected;
use FountainTrade\Invoicing\Contracts\ExternalInvoiceDraft;
use FountainTrade\Invoicing\Contracts\ExternalInvoiceLine;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final readonly class OrderDocuments
{
    public const string FLAG = 'channels.order-documents';

    public const string PERMISSION = 'channels.orders.documents';

    public const string SOURCE = 'channels';

    private const int MAX_NAME = 255;

    public function __construct(
        private ChannelsGate $gate,
        private CustomerResolver $customers,
        private ExternalDraftInvoices $drafts,
    ) {}

    /**
     * @throws InvalidChannelOperation
     */
    public function linkCustomer(int $orderId, ?int $connectionId = null): OrderDocumentResult
    {
        $this->authorize();

        return DB::transaction(function () use ($orderId, $connectionId): OrderDocumentResult {
            $order = $this->lock($orderId, $connectionId);

            if ($order->customer_id !== null) {
                return new OrderDocumentResult($order->id, $order->customer_id, $order->invoice_id, false);
            }

            $buyer = $this->buyer($order);

            try {
                $resolution = $this->customers->findOrCreate(new ExternalCustomer(
                    name: $buyer['name'],
                    source: self::SOURCE,
                    sourceReference: 'order:'.$order->id,
                    type: $buyer['company'] && $buyer['country'] === 'HU' ? CustomerType::DomesticCompany : CustomerType::PrivatePerson,
                    email: $buyer['email'],
                    phone: $buyer['phone'],
                    countryCode: $buyer['country'],
                    postalCode: $buyer['postal_code'],
                    city: $buyer['city'],
                    addressLine: $buyer['address'],
                ));
            } catch (ExternalCustomerRejected $rejected) {
                throw InvalidChannelOperation::because($rejected->reason === 'module_not_entitled' ? 'customers_unavailable' : 'customer_rejected');
            }

            $order->forceFill(['customer_id' => $resolution->customer->id])->save();

            return new OrderDocumentResult($order->id, $resolution->customer->id, $order->invoice_id, true);
        });
    }

    /**
     * @throws InvalidChannelOperation
     */
    public function createInvoiceDraft(int $orderId, ?int $connectionId = null): OrderDocumentResult
    {
        $this->authorize();

        return DB::transaction(function () use ($orderId, $connectionId): OrderDocumentResult {
            $order = $this->lock($orderId, $connectionId);
            $reference = 'order-'.$order->id;

            if ($order->invoice_id !== null) {
                return new OrderDocumentResult($order->id, $order->customer_id, $order->invoice_id, false);
            }

            try {
                $existing = $this->drafts->find(self::SOURCE, $reference);

                if ($existing !== null) {
                    $order->forceFill(['invoice_id' => $existing->invoiceId])->save();

                    return new OrderDocumentResult($order->id, $order->customer_id, $existing->invoiceId, false);
                }

                $result = $this->drafts->create($this->draft($order, $reference));
            } catch (ExternalDraftRejected $rejected) {
                throw InvalidChannelOperation::because(match ($rejected->reason) {
                    'totals_mismatch' => 'draft_totals_mismatch',
                    'feature_disabled', 'module_not_entitled' => 'invoicing_unavailable',
                    default => 'draft_rejected',
                });
            }

            $order->forceFill(['invoice_id' => $result->invoiceId])->save();

            return new OrderDocumentResult($order->id, $order->customer_id, $result->invoiceId, $result->created);
        });
    }

    private function authorize(): void
    {
        $this->gate->assert(OrderIngest::FLAG);

        if (Auth::check()) {
            $this->gate->authorize(self::FLAG, self::PERMISSION);

            return;
        }

        $this->gate->assert(self::FLAG);
    }

    private function lock(int $orderId, ?int $connectionId): Order
    {
        $order = Order::query()
            ->whereKey($orderId)
            ->whereIn('connection_id', Connection::query()->select('id'))
            ->when($connectionId !== null, static fn ($query) => $query->where('connection_id', $connectionId))
            ->lockForUpdate()
            ->first() ?? throw InvalidChannelOperation::because('order_not_found');

        if ($order->status !== Order::APPROVED) {
            throw InvalidChannelOperation::because('order_not_documentable');
        }

        return $order;
    }

    /**
     * @return array{name: string, company: bool, email: string|null, phone: string|null, country: string, postal_code: string|null, city: string|null, address: string|null}
     */
    private function buyer(Order $order): array
    {
        $data = $order->buyer ?? [];
        $text = static function (string $key) use ($data): ?string {
            $value = isset($data[$key]) ? trim($data[$key]) : '';

            return $value === '' ? null : $value;
        };

        $company = $text('billing_company');
        $person = trim(($text('billing_first_name') ?? '').' '.($text('billing_last_name') ?? ''));
        $name = $company ?? ($person === '' ? null : $person);
        $country = strtoupper($text('billing_country') ?? '');

        if ($name === null || mb_strlen($name) > self::MAX_NAME || preg_match('/^[A-Z]{2}$/', $country) !== 1) {
            throw InvalidChannelOperation::because('buyer_incomplete');
        }

        $address = trim(($text('billing_address_1') ?? '').' '.($text('billing_address_2') ?? ''));

        return [
            'name' => $name,
            'company' => $company !== null,
            'email' => $text('billing_email'),
            'phone' => $text('billing_phone'),
            'country' => $country,
            'postal_code' => $text('billing_postcode'),
            'city' => $text('billing_city'),
            'address' => $address === '' ? null : $address,
        ];
    }

    private function draft(Order $order, string $reference): ExternalInvoiceDraft
    {
        $buyer = $this->buyer($order);
        $digits = Currency::of($order->currency_code)->fractionDigits;

        if ($digits > 2) {
            throw InvalidChannelOperation::because('draft_rejected');
        }

        $lines = [];
        $net = 0;
        $tax = 0;

        $rows = OrderLine::query()
            ->where('tenant_id', $order->tenant_id)
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            if (BigDecimal::of((string) $row->quantity)->isZero()) {
                continue;
            }

            $lines[] = $this->line($row->name, (string) $row->quantity, $row->line_net, $row->vat_rate_basis_points, $digits);
            $net += $row->line_net;
            $tax += $row->line_tax;
        }

        $shippingNet = $order->net_total - $net;
        $shippingTax = $order->tax_total - $tax;

        if ($order->shipping_gross > 0) {
            if ($shippingNet <= 0 || $shippingTax < 0) {
                throw InvalidChannelOperation::because('draft_rejected');
            }

            $rate = (int) round($shippingTax * 10000 / $shippingNet);
            $lines[] = $this->line(__('channels::channels.documents.shipping'), '1', $shippingNet, $rate, $digits);
        }

        return new ExternalInvoiceDraft(
            source: self::SOURCE,
            reference: $reference,
            currency: $order->currency_code,
            buyerName: $buyer['name'],
            buyerCountryCode: $buyer['country'],
            lines: $lines,
            buyerPostalCode: $buyer['postal_code'],
            buyerCity: $buyer['city'],
            buyerAddressLine: $buyer['address'],
            buyerEmail: $buyer['email'],
            expectedTotals: ['net' => $order->net_total, 'vat' => $order->tax_total, 'gross' => $order->gross_total],
        );
    }

    private function line(string $name, string $quantity, int $netMinor, ?int $rateBasisPoints, int $digits): ExternalInvoiceLine
    {
        if ($rateBasisPoints === null || $rateBasisPoints <= 0) {
            throw InvalidChannelOperation::because('draft_rejected');
        }

        try {
            $qty = BigDecimal::of(str_contains($quantity, '.') ? rtrim(rtrim($quantity, '0'), '.') : $quantity);
        } catch (MathException) {
            throw InvalidChannelOperation::because('draft_rejected');
        }

        if ($qty->isNegativeOrZero() || $qty->getScale() > 3) {
            throw InvalidChannelOperation::because('draft_rejected');
        }

        try {
            $unit = BigDecimal::of($netMinor)->dividedBy($qty, 0, RoundingMode::Unnecessary)->toBigInteger();
            $quantityText = (string) $qty;
        } catch (RoundingNecessaryException) {
            $unit = BigInteger::of($netMinor);
            $quantityText = '1';
            $name = $name.' ('.$qty.')';
        }

        return new ExternalInvoiceLine(
            description: mb_substr($name, 0, self::MAX_NAME),
            quantity: $quantityText,
            unitPrice: (string) BigDecimal::ofUnscaledValue($unit, $digits),
            vatRateBasisPoints: $rateBasisPoints,
        );
    }
}
