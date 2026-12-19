<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class ReceiptProductionWork
{
    public function openForTenant(int $tenantId): int
    {
        return $this->submissions()->where('tenant_id', $tenantId)->count();
    }

    public function openAnywhere(): int
    {
        return $this->submissions()->count();
    }

    private function submissions(): Builder
    {
        return DB::table('receipt_data_submissions')
            ->where('environment', NavEnvironment::Production->value)
            ->where(static function (Builder $open): void {
                $open->whereIn('status', [
                    ReceiptSubmissionStatus::Queued->value,
                    ReceiptSubmissionStatus::Submitting->value,
                    ReceiptSubmissionStatus::RetryScheduled->value,
                    ReceiptSubmissionStatus::Conflict->value,
                ])->orWhere('outcome_uncertain', true);
            });
    }
}
