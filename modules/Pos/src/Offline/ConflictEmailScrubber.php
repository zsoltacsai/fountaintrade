<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Offline;

use FountainTrade\Pos\Models\OfflineConflict;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

final class ConflictEmailScrubber
{
    private const int CHUNK_SIZE = 200;

    public function forDevice(int $deviceId): int
    {
        return $this->scrub(OfflineConflict::withoutTenantScope()->where('device_id', $deviceId), false);
    }

    public function createdBefore(Carbon $cutoff, bool $dryRun = false): int
    {
        return $this->scrub(OfflineConflict::withoutTenantScope()->where('created_at', '<', $cutoff), $dryRun);
    }

    /**
     * @param  Builder<OfflineConflict>  $query
     */
    private function scrub(Builder $query, bool $dryRun): int
    {
        $query->whereNotNull('payload->receipt_email');

        if ($dryRun) {
            return $query->count();
        }

        $scrubbed = 0;

        $query->chunkById(self::CHUNK_SIZE, function (Collection $conflicts) use (&$scrubbed): void {
            foreach ($conflicts as $conflict) {
                $payload = $conflict->payload;
                unset($payload['receipt_email']);
                $conflict->update(['payload' => $payload]);
                $scrubbed++;
            }
        });

        return $scrubbed;
    }
}
