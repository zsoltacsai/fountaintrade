<?php

declare(strict_types=1);

use App\Console\Commands\UpdatesSync;
use FountainTrade\Core\Console\Commands\PruneAuditLogs;
use FountainTrade\Core\Console\Commands\PruneConsentLogs;
use FountainTrade\Import\Console\PruneImports;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(PruneAuditLogs::NAME)->daily();
Schedule::command(PruneConsentLogs::NAME)->daily();
Schedule::command(PruneImports::NAME)->daily();

Schedule::command(UpdatesSync::NAME)->everyTenMinutes()->withoutOverlapping();
