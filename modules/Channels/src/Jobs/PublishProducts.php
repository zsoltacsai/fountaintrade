<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Jobs;

use Carbon\CarbonInterface;
use FountainTrade\Channels\Services\ProductPublisher;
use FountainTrade\Core\Contracts\Features\RequiresFeature;
use FountainTrade\Core\Contracts\Queue\TenantFairness;
use FountainTrade\Core\Contracts\Tenancy\TenantAware;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class PublishProducts implements ShouldBeUniqueUntilProcessing, ShouldQueue, TenantAware
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 0;

    public int $maxExceptions = 3;

    public int $timeout = 300;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $targetTenantId, public readonly int $connectionId)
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
        return $this->targetTenantId.':'.$this->connectionId;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RequiresFeature(ProductPublisher::FLAG), new TenantFairness];
    }

    public function handle(ProductPublisher $publisher): void
    {
        $next = $publisher->run($this->connectionId, $this->targetTenantId);

        if ($next !== null) {
            self::dispatch($this->targetTenantId, $this->connectionId)->delay(now()->addSeconds(min(max(1, $next), 3600)));
        }
    }
}
