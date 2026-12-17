<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Contracts\RemoteOrder;
use FountainTrade\Channels\Contracts\RemoteOrderLine;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\Order;
use FountainTrade\Channels\Models\OrderLine;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Channels\Notifications\NoticeSender;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Psr\Log\LoggerInterface;

final readonly class OrderIngest
{
    public const string FLAG = 'channels.orders';

    public const int MAX_LINES = 500;

    private const int MAX_BUYER_FIELDS = 40;

    public function __construct(
        private ChannelsGate $gate,
        private ConnectorSessions $sessions,
        private VatRateResolver $vat,
        private OpenOrderMarker $marker,
        private Repository $config,
        private LoggerInterface $logger,
        private NoticeSender $notices,
        private BuyerEmailHash $emailHash,
    ) {}

    /**
     * @throws ConnectorFailure
     * @throws InvalidChannelOperation
     */
    public function ingestExternal(int $connectionId, string $externalId, string $source): OrderOutcome
    {
        $this->gate->assert(self::FLAG);

        $connection = Connection::query()->find($connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');
        $outcome = OrderOutcome::Skipped;

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $startedAt = now()->toImmutable();
            $session = $this->sessions->open($connectionId, [ConnectionStatus::Active, ConnectionStatus::Degraded]);
            $remote = $session->connector->fetchOrder($session->access, $externalId);

            if ($remote === null) {
                return $this->gone($connection, $externalId);
            }

            $outcome = $this->apply($connection, $remote, $startedAt, $source);

            if ($outcome !== OrderOutcome::NeedsReread) {
                return $outcome;
            }
        }

        return OrderOutcome::Discarded;
    }

    public function apply(Connection $connection, RemoteOrder $remote, CarbonImmutable $startedAt, string $source): OrderOutcome
    {
        $this->gate->assert(self::FLAG);

        if (Connection::query()->whereKey($connection->id)->doesntExist()) {
            throw InvalidChannelOperation::because('connection_not_found');
        }

        $alreadyFlagged = (bool) Order::query()->where('connection_id', $connection->id)->where('external_id', $remote->externalId)->value('changed_after_approval');

        try {
            [$outcome, $products] = $this->transact($connection, $remote, $startedAt, $source);
        } catch (UniqueConstraintViolationException) {
            [$outcome, $products] = $this->transact($connection, $remote, $startedAt, $source);
        }

        if ($outcome === OrderOutcome::ChangedAfterApproval && ! $alreadyFlagged) {
            $this->notices->send($connection->tenant_id, $connection->id, 'order_changed_after_approval', ['number' => $remote->number]);
        }

        if ($products !== []) {
            $this->marker->mark($connection->tenant_id, $products);
        }

        return $outcome;
    }

    private function gone(Connection $connection, string $externalId): OrderOutcome
    {
        [$outcome, $products] = DB::transaction(function () use ($connection, $externalId): array {
            $order = Order::query()->where('connection_id', $connection->id)->where('external_id', $externalId)->lockForUpdate()->first();

            return $order !== null && $this->open($order) ? $this->cancel($order) : [OrderOutcome::Skipped, []];
        });

        if ($products !== []) {
            $this->marker->mark($connection->tenant_id, $products);
        }

        return $outcome;
    }

    /**
     * @return array{0: OrderOutcome, 1: list<int>}
     */
    private function transact(Connection $connection, RemoteOrder $remote, CarbonImmutable $startedAt, string $source): array
    {
        return DB::transaction(function () use ($connection, $remote, $startedAt, $source): array {
            $order = Order::query()->where('connection_id', $connection->id)->where('external_id', $remote->externalId)->lockForUpdate()->first();

            if (in_array($remote->externalStatus, OrderSettingsData::CANCELLING_STATUSES, true)) {
                if ($order !== null && $order->status === Order::APPROVED && $remote->modifiedAt->getTimestamp() >= $order->external_modified_at->getTimestamp()) {
                    $order->forceFill([
                        'external_modified_at' => $remote->modifiedAt,
                        'external_status' => mb_substr($remote->externalStatus, 0, 32),
                        'last_fetched_at' => $startedAt,
                        'version' => $order->version + 1,
                        'changed_after_approval' => true,
                    ])->save();

                    return [OrderOutcome::ChangedAfterApproval, []];
                }

                if ($order === null || ! $this->open($order)) {
                    return [OrderOutcome::Skipped, []];
                }

                return $remote->modifiedAt->getTimestamp() < $order->external_modified_at->getTimestamp() ? [OrderOutcome::Discarded, []] : $this->cancel($order);
            }

            if (! in_array($remote->externalStatus, OrderSettingsData::of($connection)->importStatuses, true)) {
                return [OrderOutcome::Skipped, []];
            }

            $hash = $this->hash($remote);

            if ($order === null) {
                return $this->create($connection, $remote, $hash, $startedAt, $source);
            }

            if (in_array($order->status, [Order::REJECTED, Order::CANCELLED], true)) {
                return [OrderOutcome::Unchanged, []];
            }

            $decision = $this->decide($order, $remote, $hash, $startedAt);

            if ($decision === 'discard') {
                return [OrderOutcome::Discarded, []];
            }

            if ($decision === 'reread') {
                return [OrderOutcome::NeedsReread, []];
            }

            if ($decision === 'noop') {
                if ($startedAt->greaterThan($order->last_fetched_at)) {
                    $order->forceFill(['last_fetched_at' => $startedAt])->save();
                }

                return [OrderOutcome::Unchanged, []];
            }

            if ($order->status === Order::APPROVED) {
                $order->forceFill([
                    'external_modified_at' => $remote->modifiedAt,
                    'external_revision' => $remote->revision,
                    'content_hash' => $hash,
                    'last_fetched_at' => $startedAt,
                    'version' => $order->version + 1,
                    'changed_after_approval' => true,
                ])->save();

                return [OrderOutcome::ChangedAfterApproval, []];
            }

            return $this->update($connection, $order, $remote, $hash, $startedAt);
        });
    }

    private function decide(Order $order, RemoteOrder $remote, string $hash, CarbonImmutable $startedAt): string
    {
        $compared = $remote->modifiedAt->getTimestamp() <=> $order->external_modified_at->getTimestamp();

        if ($compared < 0) {
            return 'discard';
        }

        if ($compared > 0) {
            return 'apply';
        }

        if ($remote->revision !== null && $order->external_revision !== null && strnatcmp($remote->revision, $order->external_revision) > 0) {
            return 'apply';
        }

        if ($hash === $order->content_hash) {
            return 'noop';
        }

        return $startedAt->greaterThan($order->last_fetched_at) ? 'apply' : 'reread';
    }

    /**
     * @return array{0: OrderOutcome, 1: list<int>}
     */
    private function create(Connection $connection, RemoteOrder $remote, string $hash, CarbonImmutable $startedAt, string $source): array
    {
        $cap = (int) $this->config->get('channels.orders_per_hour', 2000);

        if (Order::query()->where('connection_id', $connection->id)->where('first_received_at', '>=', now()->subHour())->count() >= $cap) {
            $this->logger->warning('channels.order_intake_capped', ['tenant_id' => $connection->tenant_id, 'connection_id' => $connection->id]);

            return [OrderOutcome::Throttled, []];
        }

        $order = new Order;
        $order->forceFill([
            'tenant_id' => $connection->tenant_id,
            'connection_id' => $connection->id,
            'external_id' => mb_substr($remote->externalId, 0, 64),
            'source' => $source,
            'first_received_at' => now(),
            'version' => 1,
            ...$this->fields($connection->tenant_id, $remote, $hash, $startedAt),
        ]);

        return $this->store($connection, $order, $remote, OrderOutcome::Created, []);
    }

    /**
     * @return array{0: OrderOutcome, 1: list<int>}
     */
    private function update(Connection $connection, Order $order, RemoteOrder $remote, string $hash, CarbonImmutable $startedAt): array
    {
        $before = $order->status === Order::RECEIVED || $order->status === Order::NEEDS_ATTENTION ? $this->productIds($order) : [];
        $order->forceFill([...$this->fields($order->tenant_id, $remote, $hash, $startedAt), 'version' => $order->version + 1]);

        return $this->store($connection, $order, $remote, OrderOutcome::Updated, $before);
    }

    /**
     * @param  list<int>  $before
     * @return array{0: OrderOutcome, 1: list<int>}
     */
    private function store(Connection $connection, Order $order, RemoteOrder $remote, OrderOutcome $outcome, array $before): array
    {
        [$attention, $lines] = $this->evaluate($connection, $remote);
        $order->forceFill(['attention' => $attention === [] ? null : $attention, 'status' => $attention === [] ? Order::RECEIVED : Order::NEEDS_ATTENTION])->save();

        OrderLine::query()->where('order_id', $order->id)->delete();
        $now = now();

        OrderLine::query()->insert(array_map(static fn (array $line): array => [...$line, 'tenant_id' => $order->tenant_id, 'order_id' => $order->id, 'created_at' => $now, 'updated_at' => $now], $lines));

        $products = array_values(array_unique([...$before, ...array_values(array_filter(array_map(static fn (array $line): ?int => $line['product_id'], $lines)))]));

        return [$outcome, $products];
    }

    /**
     * @return array<string, mixed>
     */
    private function fields(int $tenantId, RemoteOrder $remote, string $hash, CarbonImmutable $startedAt): array
    {
        $buyer = [];

        foreach (array_slice($remote->buyer, 0, self::MAX_BUYER_FIELDS, true) as $key => $value) {
            $buyer[mb_substr((string) $key, 0, 64)] = mb_substr((string) $value, 0, 255);
        }

        return [
            'number' => mb_substr($remote->number, 0, 64),
            'external_status' => mb_substr($remote->externalStatus, 0, 32),
            'currency_code' => strtoupper(mb_substr($remote->currencyCode, 0, 3)),
            'net_total' => $remote->netTotalMinor,
            'tax_total' => $remote->taxTotalMinor,
            'gross_total' => $remote->grossTotalMinor,
            'shipping_gross' => $remote->shippingGrossMinor,
            'discount_gross' => $remote->discountGrossMinor,
            'prices_include_tax' => $remote->pricesIncludeTax,
            'placed_at' => $remote->placedAt,
            'paid_at' => $remote->paidAt,
            'external_modified_at' => $remote->modifiedAt,
            'external_revision' => $remote->revision === null ? null : mb_substr($remote->revision, 0, 64),
            'content_hash' => $hash,
            'last_fetched_at' => $startedAt,
            'buyer' => $buyer === [] ? null : $buyer,
            'buyer_email_hash' => $this->emailHash->for($tenantId, $this->emailHash->emailOf($buyer)),
            'buyer_note' => $remote->buyerNote === null ? null : mb_substr($remote->buyerNote, 0, 2000),
            'payment_method_title' => $remote->paymentMethodTitle === null ? null : mb_substr($remote->paymentMethodTitle, 0, 120),
        ];
    }

    /**
     * @return array{0: list<string>, 1: list<array<string, mixed>>}
     */
    private function evaluate(Connection $connection, RemoteOrder $remote): array
    {
        $tenant = DB::table('tenants')->where('id', $connection->tenant_id)->first(['currency_code', 'country_code']);
        $reasons = [];

        if ($tenant === null || strtoupper($remote->currencyCode) !== strtoupper((string) $tenant->currency_code)) {
            $reasons[] = 'currency_mismatch';
        }

        $rates = [];

        foreach ($this->vat->forCountry((string) ($tenant->country_code ?? ''), $remote->placedAt) as $rate) {
            $rates[$rate->rateBasisPoints] = true;
        }

        $remoteLines = array_slice($remote->lines, 0, self::MAX_LINES);

        if (count($remote->lines) > self::MAX_LINES) {
            $reasons[] = 'too_many_lines';
        }

        $productIds = array_values(array_unique(array_map(static fn (RemoteOrderLine $line): string => $line->externalProductId, array_filter($remoteLines, static fn (RemoteOrderLine $line): bool => $line->kind === 'product'))));
        $links = $productIds === []
            ? collect()
            : ProductLink::query()->where('connection_id', $connection->id)->whereIn('external_id', $productIds)->where('status', LinkStatus::Linked->value)->get()->keyBy('external_id');

        $lines = [];
        $gross = 0;
        $net = 0;
        $tax = 0;

        foreach ($remoteLines as $line) {
            $quantity = $line->quantity;

            if (! OrderQuantity::isValid($quantity)) {
                $reasons[] = 'invalid_quantity';
                $quantity = '0';
            }

            $link = $line->kind === 'product' && $quantity !== '0' ? $links->get($line->externalProductId) : null;

            if ($line->kind === 'product' && $link === null && $quantity !== '0') {
                $reasons[] = 'unlinked_line';
            }

            if ($line->vatRateBasisPoints === null || ! isset($rates[$line->vatRateBasisPoints])) {
                $reasons[] = 'unknown_vat_rate';
            }

            if ($line->lineNetMinor + $line->lineTaxMinor !== $line->lineGrossMinor) {
                $reasons[] = 'totals_mismatch';
            }

            $gross += $line->lineGrossMinor;
            $net += $line->lineNetMinor;
            $tax += $line->lineTaxMinor;
            $lines[] = [
                'external_line_id' => mb_substr($line->externalLineId, 0, 64),
                'kind' => mb_substr($line->kind, 0, 12),
                'external_product_id' => mb_substr($line->externalProductId, 0, 64),
                'sku' => $line->sku === null ? null : mb_substr($line->sku, 0, 190),
                'name' => mb_substr($line->name, 0, 255),
                'quantity' => $quantity,
                'unit_price_net' => $line->unitPriceNetMinor,
                'unit_price_gross' => $line->unitPriceGrossMinor,
                'vat_rate_basis_points' => $line->vatRateBasisPoints,
                'line_net' => $line->lineNetMinor,
                'line_tax' => $line->lineTaxMinor,
                'line_gross' => $line->lineGrossMinor,
                'link_id' => $link?->id,
                'product_id' => $link?->product_id,
            ];
        }

        $shippingNet = $remote->netTotalMinor - $net;
        $shippingTax = $remote->taxTotalMinor - $tax;

        if ($gross + $remote->shippingGrossMinor !== $remote->grossTotalMinor || $shippingNet < 0 || $shippingTax < 0 || $shippingNet + $shippingTax !== $remote->shippingGrossMinor) {
            $reasons[] = 'totals_mismatch';
        }

        return [array_values(array_unique($reasons)), $lines];
    }

    /**
     * @return array{0: OrderOutcome, 1: list<int>}
     */
    private function cancel(Order $order): array
    {
        $products = $this->productIds($order);
        $order->forceFill(['status' => Order::CANCELLED, 'attention' => null, 'version' => $order->version + 1])->save();

        return [OrderOutcome::Cancelled, $products];
    }

    private function open(Order $order): bool
    {
        return in_array($order->status, [Order::RECEIVED, Order::NEEDS_ATTENTION], true);
    }

    /**
     * @return list<int>
     */
    private function productIds(Order $order): array
    {
        return array_values(array_map('intval', OrderLine::query()->where('order_id', $order->id)->whereNotNull('product_id')->pluck('product_id')->unique()->all()));
    }

    private function hash(RemoteOrder $remote): string
    {
        $lines = array_map(static fn (RemoteOrderLine $line): array => [
            $line->externalLineId, $line->kind, $line->externalProductId, $line->sku, $line->name, $line->quantity,
            $line->unitPriceNetMinor, $line->unitPriceGrossMinor, $line->vatRateBasisPoints, $line->lineNetMinor, $line->lineTaxMinor, $line->lineGrossMinor,
        ], $remote->lines);
        usort($lines, static fn (array $a, array $b): int => strcmp((string) $a[0], (string) $b[0]));
        $buyer = $remote->buyer;
        ksort($buyer);

        return hash('sha256', (string) json_encode([
            $remote->externalStatus, $remote->currencyCode, $remote->netTotalMinor, $remote->taxTotalMinor, $remote->grossTotalMinor,
            $remote->shippingGrossMinor, $remote->discountGrossMinor, $remote->pricesIncludeTax, $remote->paidAt?->getTimestamp(),
            $remote->paymentMethodTitle, $remote->buyerNote, $buyer, $lines,
        ], JSON_THROW_ON_ERROR));
    }
}
