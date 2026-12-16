<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Jobs;

use Carbon\CarbonInterface;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Models\InboundEvent;
use FountainTrade\Channels\Services\OrderIngest;
use FountainTrade\Channels\Services\Webhooks;
use FountainTrade\Core\Contracts\Features\RequiresFeature;
use FountainTrade\Core\Contracts\Queue\TenantFairness;
use FountainTrade\Core\Contracts\Tenancy\TenantAware;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

final class ProcessInboundEvent implements ShouldBeUniqueUntilProcessing, ShouldQueue, TenantAware
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const int REREAD_INTERVAL_SECONDS = 10;

    public int $tries = 0;

    public int $maxExceptions = 3;

    public int $timeout = 120;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $targetTenantId, public readonly int $eventId)
    {
        $this->onQueue('channels');
    }

    public function tenantId(): int
    {
        return $this->targetTenantId;
    }

    public function retryUntil(): CarbonInterface
    {
        return now()->addHours(6);
    }

    public function uniqueId(): string
    {
        return $this->targetTenantId.':'.$this->eventId;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RequiresFeature(Webhooks::FLAG), new TenantFairness];
    }

    public function handle(OrderIngest $orders): void
    {
        $event = InboundEvent::query()->find($this->eventId);

        if ($event === null || $event->status !== InboundEvent::RECEIVED) {
            return;
        }

        $gate = 'channels:reread:'.$event->connection_id.':'.$event->resource_type.':'.$event->external_id;
        $admitted = Cache::add($gate, 1, self::REREAD_INTERVAL_SECONDS);

        $status = InboundEvent::IGNORED;

        if ($admitted && $event->resource_type === 'order') {
            $status = $this->reread($orders, $event);
        }

        InboundEvent::query()->whereKey($event->id)->where('status', InboundEvent::RECEIVED)->update([
            'status' => $status,
            'reread_at' => $admitted ? now() : null,
            'processed_at' => now(),
        ]);
    }

    private function reread(OrderIngest $orders, InboundEvent $event): string
    {
        try {
            $orders->ingestExternal($event->connection_id, $event->external_id, 'webhook');
        } catch (ConnectorFailure|InvalidChannelOperation) {
            return InboundEvent::FAILED;
        }

        return InboundEvent::PROCESSED;
    }
}
