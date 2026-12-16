<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Console;

use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionStatus;
use FountainTrade\ReceiptData\Jobs\SubmitReceiptData;
use FountainTrade\ReceiptData\Models\ReceiptSubmission;
use FountainTrade\ReceiptData\Services\NavReceiptEndpoint;
use FountainTrade\ReceiptData\Services\ReceiptDataGate;
use FountainTrade\ReceiptData\Services\ReceiptSubmissionRunner;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

final class ProcessDueReceiptSubmissionsCommand extends Command
{
    public const string NAME = 'ft:receipt-data:process-due';

    private const int STALE_QUEUED_SECONDS = 600;

    protected $signature = 'ft:receipt-data:process-due';

    protected $description = 'Re-dispatch NAV eNyugta submissions whose retry is due or whose worker was lost';

    public function handle(ManagesTenantContext $tenants, FeatureFlags $features, ReceiptDataGate $gate): int
    {
        $dispatched = 0;

        $tenants->forEachTenant(function (string $tenantId) use ($features, $gate, &$dispatched): void {
            if (! $features->active(ReceiptSubmissionRunner::FEATURE) || ! $gate->enabled()) {
                return;
            }

            $now = now();
            $production = NavReceiptEndpoint::productionAllowed();

            ReceiptSubmission::query()
                ->when(! $production, static fn (Builder $query) => $query->where('environment', NavEnvironment::Sandbox->value))
                ->where(static function (Builder $query) use ($now): void {
                    $query->where(static function (Builder $retry) use ($now): void {
                        $retry->where('status', ReceiptSubmissionStatus::RetryScheduled->value)->where('next_attempt_at', '<=', $now);
                    })->orWhere(static function (Builder $queued) use ($now): void {
                        $queued->where('status', ReceiptSubmissionStatus::Queued->value)
                            ->where('updated_at', '<', $now->copy()->subSeconds(self::STALE_QUEUED_SECONDS));
                    })->orWhere(static function (Builder $lost) use ($now): void {
                        $lost->where('status', ReceiptSubmissionStatus::Submitting->value)->where('locked_until', '<', $now);
                    });
                })
                ->pluck('id')
                ->each(static function (int $id) use ($tenantId, &$dispatched): void {
                    SubmitReceiptData::dispatch((int) $tenantId, $id);
                    $dispatched++;
                });
        });

        $this->info(sprintf('Dispatched %d submission(s).', $dispatched));

        return self::SUCCESS;
    }
}
