<?php

declare(strict_types=1);

namespace FountainTrade\Import\Jobs;

use FountainTrade\Core\Contracts\Tenancy\TenantAware;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Services\RunProcessor;
use FountainTrade\Import\Services\RunReverter;
use FountainTrade\Import\Support\ImportPhase;
use FountainTrade\Import\Support\ImportStatus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

final class ProcessImportRun implements ShouldQueue, TenantAware
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 3600;

    /** @var list<int> */
    public array $backoff = [15, 60];

    public function __construct(
        public readonly int $tenantId,
        public readonly int $runId,
        public readonly string $phase,
    ) {}

    public function tenantId(): int
    {
        return $this->tenantId;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('import-run:'.$this->runId))->expireAfter($this->timeout)->dontRelease()];
    }

    public function handle(RunProcessor $processor, RunReverter $reverter): void
    {
        $run = ImportRun::query()->findOrFail($this->runId);

        if ($run->tenant_id !== $this->tenantId) {
            throw new RuntimeException('Import run tenant context mismatch.');
        }

        $phase = ImportPhase::from($this->phase);

        if (! $this->expectedState($run, $phase)) {
            return;
        }

        if ($phase === ImportPhase::Revert) {
            $reverter->process($run);

            return;
        }

        if ($phase === ImportPhase::Apply) {
            if ($run->cancel_requested_at !== null) {
                $processor->cancel($run);

                return;
            }

            $run->forceFill(['status' => ImportStatus::Running, 'started_at' => $run->started_at ?? now(), 'heartbeat_at' => now()])->save();
        }

        $processor->process($run, $phase);
    }

    public function failed(Throwable $exception): void
    {
        app(LoggerInterface::class)->error('import.job_failed', ['run_id' => $this->runId, 'error' => $exception::class]);

        ImportRun::forTenant($this->tenantId, function (): void {
            $run = ImportRun::query()->find($this->runId);

            if (! $run instanceof ImportRun || ! $run->status->isActive()) {
                return;
            }

            if ($run->status === ImportStatus::Reverting) {
                app(RunReverter::class)->fail($run, 'internal');

                return;
            }

            app(RunProcessor::class)->fail($run, ImportPhase::from($this->phase), 'internal');
        });
    }

    private function expectedState(ImportRun $run, ImportPhase $phase): bool
    {
        return match ($phase) {
            ImportPhase::Validate => $run->status === ImportStatus::Validating,
            ImportPhase::DryRun => $run->status === ImportStatus::DryRunning,
            ImportPhase::Apply => in_array($run->status, [ImportStatus::Queued, ImportStatus::Running], true),
            ImportPhase::Revert => $run->status === ImportStatus::Reverting,
        };
    }
}
