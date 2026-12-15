<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Jobs;

use DateTimeInterface;
use FountainTrade\Channels\Services\LinkWizardRunner;
use FountainTrade\Core\Contracts\Features\RequiresFeature;
use FountainTrade\Core\Contracts\Queue\TenantFairness;
use FountainTrade\Core\Contracts\Tenancy\TenantAware;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class ProcessLinkWizardPage implements ShouldQueue, TenantAware
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 0;

    public int $maxExceptions = 3;

    public int $timeout = 120;

    public function __construct(public readonly int $targetTenantId, public readonly int $runId)
    {
        $this->onQueue('channels');
    }

    public function tenantId(): int
    {
        return $this->targetTenantId;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RequiresFeature('channels.connections'), new TenantFairness];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(6);
    }

    public function handle(LinkWizardRunner $runner): void
    {
        $outcome = $runner->processPage($this->runId);

        if ($outcome->more) {
            self::dispatch($this->targetTenantId, $this->runId)->delay($outcome->delaySeconds);
        }
    }
}
