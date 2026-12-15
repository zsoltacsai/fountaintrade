<?php

declare(strict_types=1);

use App\Console\Commands\MonitorHeartbeat;
use App\Console\Commands\UpdatesSync;
use FountainTrade\Core\Console\Commands\AnonymizeExpiredRecords;
use FountainTrade\Core\Console\Commands\FinalizeDeletedTenants;
use FountainTrade\Core\Console\Commands\PruneAuditLogs;
use FountainTrade\Core\Console\Commands\PruneConsentLogs;
use FountainTrade\Core\Console\Commands\PruneInvitations;
use FountainTrade\Core\Console\Commands\PruneNotifications;
use FountainTrade\Core\Console\Commands\PruneTenantExports;
use FountainTrade\Core\Console\Commands\PruneUnverifiedRegistrations;
use FountainTrade\Core\Console\Commands\PurgeDeletedTenants;
use FountainTrade\Core\Console\Commands\RemindPrivacyDeadlines;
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
Schedule::command(MonitorHeartbeat::NAME)->everyMinute();
Schedule::command(PruneNotifications::NAME)->daily();
Schedule::command(PruneInvitations::NAME)->daily();
Schedule::command(PruneUnverifiedRegistrations::NAME)->hourly()->withoutOverlapping();
Schedule::command(PruneTenantExports::NAME)->daily();
Schedule::command(PurgeDeletedTenants::NAME)->daily()->withoutOverlapping();
Schedule::command(RemindPrivacyDeadlines::NAME)->daily()->withoutOverlapping();
Schedule::command(AnonymizeExpiredRecords::NAME)->daily()->withoutOverlapping();
Schedule::command(FinalizeDeletedTenants::NAME)->daily()->withoutOverlapping();
Schedule::command('queue:prune-failed', ['--hours' => (int) config('core_retention.failed_jobs_days', 14) * 24])->daily();

Schedule::command(UpdatesSync::NAME)->everyTenMinutes()->withoutOverlapping();
