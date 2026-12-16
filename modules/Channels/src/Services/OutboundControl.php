<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use FountainTrade\Channels\Contracts\ConnectionMode;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Events\ConnectionChanged;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Models\OutboundItem;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final readonly class OutboundControl
{
    public const array LIVE_REASONS = ['verified_in_shadow', 'owner_decision', 'other'];

    private const int MARK_CHUNK = 500;

    private const int MAX_PER_PAGE = 100;

    public function __construct(
        private ChannelsGate $gate,
        private OutboundQuantity $quantity,
        private OutboundMarker $marker,
        private LocationDirectory $locations,
    ) {}

    public function status(int $connectionId, int $page, int $perPage): OutboundStatus
    {
        $this->gate->authorize(OutboundDispatcher::FLAG, 'channels.sync.view');

        $connection = $this->find($connectionId);
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $page = max(1, min(10_000, $page));

        $query = OutboundItem::query()->where('connection_id', $connection->id)->where('status', OutboundItem::SHADOW);
        $total = (clone $query)->count();
        $items = $query->orderBy('id')->forPage($page, $perPage)->get();
        $links = ProductLink::query()->whereIn('id', $items->pluck('link_id')->all())->get()->keyBy('id');

        $rows = [];

        foreach ($items as $item) {
            $link = $links->get($item->link_id);

            if ($link === null) {
                continue;
            }

            $rows[] = new DeviationRow(
                $item->id,
                $item->kind,
                $link->product_id,
                $link->external_sku,
                $link->external_id,
                $item->computed_quantity ?? '0',
                $item->computed_at,
            );
        }

        return new OutboundStatus(
            OutboundSettingsData::of($connection, $this->quantity->locationIds($connection)),
            $rows,
            $total,
            OutboundItem::query()->where('connection_id', $connection->id)->whereIn('status', [OutboundItem::DIRTY, OutboundItem::SENDING])->count(),
            OutboundItem::query()->where('connection_id', $connection->id)->where('status', OutboundItem::FAILED)->count(),
        );
    }

    /**
     * @param  list<int>  $locationIds
     */
    public function configure(int $connectionId, array $locationIds, string $reserveMode, string $reserve, int $delaySeconds, int $rateLimit, bool $priceSync = false, string $priceSource = OutboundSettingsData::SOURCE_VENDOLUM): OutboundSettingsData
    {
        $this->gate->authorize(OutboundDispatcher::FLAG, Connections::SETTINGS);

        if ($priceSync) {
            $this->gate->assert(OutboundDispatcher::PRICE_FLAG);
        }

        $locationIds = array_values(array_unique(array_map('intval', $locationIds)));

        if (count($locationIds) > OutboundSettingsData::MAX_LOCATIONS
            || ! in_array($reserveMode, [OutboundSettingsData::FIXED, OutboundSettingsData::PERCENT], true)
            || $delaySeconds < 0 || $delaySeconds > OutboundSettingsData::MAX_DELAY
            || $rateLimit < OutboundSettingsData::MIN_RATE_LIMIT || $rateLimit > OutboundSettingsData::MAX_RATE_LIMIT
            || ! in_array($priceSource, [OutboundSettingsData::SOURCE_VENDOLUM, OutboundSettingsData::SOURCE_STORE], true)
            || ! $this->validReserve($reserveMode, $reserve)) {
            throw InvalidChannelOperation::because('invalid_settings');
        }

        foreach ($locationIds as $locationId) {
            if ($locationId < 1 || $this->locations->find($locationId) === null) {
                throw InvalidChannelOperation::because('invalid_location');
            }
        }

        $tenantId = 0;

        DB::transaction(function () use ($connectionId, $locationIds, $reserveMode, $reserve, $delaySeconds, $rateLimit, $priceSync, $priceSource, &$tenantId): void {
            $locked = Connection::query()->lockForUpdate()->find($connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');
            $tenantId = $locked->tenant_id;

            if ($priceSync && ! $this->currencyMatches($locked)) {
                throw InvalidChannelOperation::because('currency_mismatch');
            }

            DB::table('channels_connection_locations')->where('tenant_id', $locked->tenant_id)->where('connection_id', $locked->id)->delete();

            foreach ($locationIds as $locationId) {
                DB::table('channels_connection_locations')->insert([
                    'tenant_id' => $locked->tenant_id,
                    'connection_id' => $locked->id,
                    'location_id' => $locationId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $locked->forceFill(['settings' => [...($locked->settings ?? []), 'outbound' => [
                'reserve_mode' => $reserveMode,
                'reserve' => $reserve,
                'delay' => $delaySeconds,
                'rate_limit' => $rateLimit,
                'price_sync' => $priceSync,
                'price_source' => $priceSource,
            ]]])->save();

            if (! $priceSync) {
                OutboundItem::query()->where('connection_id', $locked->id)->where('kind', OutboundItem::KIND_PRICE)->delete();
            }
        });

        $connection = $this->find($connectionId);

        ProductLink::query()->where('connection_id', $connectionId)->where('status', LinkStatus::Linked->value)->whereNotNull('external_id')
            ->orderBy('id')
            ->pluck('id')
            ->chunk(self::MARK_CHUNK)
            ->each(function ($ids) use ($tenantId, $priceSync, $priceSource): void {
                $linkIds = array_values($ids->map(static fn (mixed $id): int => (int) $id)->all());
                $this->marker->markLinks($tenantId, $linkIds);

                if ($priceSync && $priceSource === OutboundSettingsData::SOURCE_VENDOLUM) {
                    $this->marker->markLinks($tenantId, $linkIds, OutboundItem::KIND_PRICE);
                }
            });

        return OutboundSettingsData::of($connection, $this->quantity->locationIds($connection));
    }

    public function goLive(int $connectionId, string $reason): void
    {
        $this->gate->authorize(OutboundDispatcher::FLAG, Connections::MANAGE);

        if (! in_array($reason, self::LIVE_REASONS, true)) {
            throw InvalidChannelOperation::because('invalid_reason');
        }

        DB::transaction(function () use ($connectionId, $reason): void {
            $locked = Connection::query()->lockForUpdate()->find($connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');

            if ($locked->mode === ConnectionMode::Live) {
                return;
            }

            if ($locked->status !== ConnectionStatus::Active) {
                throw InvalidChannelOperation::because('invalid_transition');
            }

            if ($this->quantity->locationIds($locked) === []) {
                throw InvalidChannelOperation::because('locations_required');
            }

            $locked->forceFill(['mode' => ConnectionMode::Live])->save();

            OutboundItem::query()->where('connection_id', $locked->id)->where('status', OutboundItem::SHADOW)->update([
                'status' => OutboundItem::DIRTY,
                'not_before' => now(),
                'computed_quantity' => null,
                'computed_at' => null,
            ]);

            event(new ConnectionChanged(
                tenantId: $locked->tenant_id,
                connectionId: $locked->id,
                action: 'went_live',
                connector: $locked->connector,
                status: $locked->status->value,
                mode: $locked->mode->value,
                reason: $reason,
                actorId: Auth::id() === null ? null : (int) Auth::id(),
                occurredAt: now()->toImmutable(),
            ));
        });
    }

    private function currencyMatches(Connection $connection): bool
    {
        $tenantCurrency = DB::table('tenants')->where('id', $connection->tenant_id)->value('currency_code');

        return is_string($tenantCurrency) && $connection->store_currency !== null && strtoupper($connection->store_currency) === strtoupper($tenantCurrency);
    }

    private function validReserve(string $mode, string $reserve): bool
    {
        if (preg_match('/^\d{1,7}(\.\d{1,3})?$/', $reserve) !== 1) {
            return false;
        }

        try {
            $value = BigDecimal::of($reserve);
        } catch (MathException) {
            return false;
        }

        return $value->isLessThanOrEqualTo($mode === OutboundSettingsData::PERCENT ? '100' : OutboundSettingsData::MAX_FIXED_RESERVE);
    }

    private function find(int $id): Connection
    {
        return Connection::query()->find($id) ?? throw InvalidChannelOperation::because('connection_not_found');
    }
}
