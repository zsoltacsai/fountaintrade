<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Console;

use FountainTrade\InvoicingHu\Models\NavTransaction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class NavStatusCommand extends Command
{
    public const string NAME = 'ft:invoicing-hu:status';

    protected $signature = self::NAME;

    protected $description = 'Show the NAV Online Számla transactions per status across all tenants (counts and the age of the oldest open one).';

    public function handle(): int
    {
        $rows = DB::table('invoicinghu_nav_transactions')
            ->selectRaw('environment, status, count(*) as total, min(created_at) as oldest')
            ->groupBy('environment', 'status')
            ->orderBy('environment')
            ->orderBy('status')
            ->get();

        if ($rows->isEmpty()) {
            $this->line('No NAV transactions recorded.');

            return self::SUCCESS;
        }

        $open = [NavTransaction::PREPARED, NavTransaction::SENT, NavTransaction::UNKNOWN];
        $table = [];

        foreach ($rows as $row) {
            $age = in_array($row->status, $open, true) && is_string($row->oldest)
                ? (string) (int) max(0, now()->diffInMinutes($row->oldest, true)).' min'
                : '-';
            $table[] = [(string) $row->environment, (string) $row->status, (string) $row->total, $age];
        }

        $this->table(['environment', 'status', 'transactions', 'oldest open'], $table);

        return self::SUCCESS;
    }
}
