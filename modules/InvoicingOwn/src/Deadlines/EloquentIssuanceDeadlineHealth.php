<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Deadlines;

use FountainTrade\InvoicingOwn\Contracts\IssuanceDeadlineHealth;
use FountainTrade\InvoicingOwn\Contracts\IssuanceDeadlineReport;
use Illuminate\Support\Facades\DB;

final readonly class EloquentIssuanceDeadlineHealth implements IssuanceDeadlineHealth
{
    public function report(): IssuanceDeadlineReport
    {
        $invalid = null;

        try {
            DeadlineThresholds::fromConfig();
        } catch (InvalidDeadlineThresholds $exception) {
            $invalid = $exception->key;
        }

        return new IssuanceDeadlineReport($invalid, DB::table('invoicing_own_settings')->whereNotNull('issuance_blocked_at')->count());
    }
}
