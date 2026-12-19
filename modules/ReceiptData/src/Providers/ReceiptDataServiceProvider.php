<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Providers;

use FountainTrade\Core\Contracts\Features\FeatureChangeGuard;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use FountainTrade\Pos\Contracts\SubmittedDayLookup;
use FountainTrade\ReceiptData\Console\CheckReceiptDeadlinesCommand;
use FountainTrade\ReceiptData\Console\ProcessDueReceiptSubmissionsCommand;
use FountainTrade\ReceiptData\Console\ProductionReadinessCommand;
use FountainTrade\ReceiptData\Console\ResolveReceiptConflictCommand;
use FountainTrade\ReceiptData\Console\RevokeProductionCredentialsCommand;
use FountainTrade\ReceiptData\Console\SaveProductionCredentialsCommand;
use FountainTrade\ReceiptData\Console\SubmitReceiptDataCommand;
use FountainTrade\ReceiptData\Console\VerifySubmittedReceiptDaysCommand;
use FountainTrade\ReceiptData\Contracts\ReceiptDataSubmissions;
use FountainTrade\ReceiptData\Privacy\ReceiptDataTenantData;
use FountainTrade\ReceiptData\Services\NavReceiptAuthToken;
use FountainTrade\ReceiptData\Services\NavReceiptClient;
use FountainTrade\ReceiptData\Services\NavReceiptReferenceData;
use FountainTrade\ReceiptData\Services\NavVatCategoryMappings;
use FountainTrade\ReceiptData\Services\ReceiptDataCredentials;
use FountainTrade\ReceiptData\Services\ReceiptDataDataPurger;
use FountainTrade\ReceiptData\Services\ReceiptProductionApprovalLookup;
use FountainTrade\ReceiptData\Services\ReceiptProductionApprovals;
use FountainTrade\ReceiptData\Services\ReceiptProductionCredentialManager;
use FountainTrade\ReceiptData\Services\ReceiptProductionFlagGuard;
use FountainTrade\ReceiptData\Services\ReceiptProductionGate;
use FountainTrade\ReceiptData\Services\ReceiptProductionWork;
use FountainTrade\ReceiptData\Services\ReceiptSubmissionService;
use FountainTrade\ReceiptData\Services\ReceiptSubmittedDays;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class ReceiptDataServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/receipt-data.php', 'receipt-data');
        $this->app->singleton(NavReceiptAuthToken::class);
        $this->app->singleton(NavReceiptReferenceData::class);
        $this->app->singleton(NavReceiptClient::class);
        $this->app->singleton(NavVatCategoryMappings::class);
        $this->app->scoped(ReceiptDataCredentials::class);
        $this->app->scoped(ReceiptProductionGate::class);
        $this->app->scoped(ReceiptProductionApprovals::class);
        $this->app->scoped(ReceiptProductionApprovalLookup::class);
        $this->app->scoped(ReceiptProductionCredentialManager::class);
        $this->app->bind(ReceiptProductionWork::class);
        $this->app->tag([ReceiptProductionFlagGuard::class], FeatureChangeGuard::TAG);
        $this->app->scoped(ReceiptDataSubmissions::class, ReceiptSubmissionService::class);
        $this->app->bind(SubmittedDayLookup::class, ReceiptSubmittedDays::class);
        $this->app->tag([ReceiptDataTenantData::class], TenantDataEraser::ERASER_TAG);
        $this->app->tag([ReceiptDataDataPurger::class], TenantDataPurger::TAG);
    }

    public function boot(): void
    {
        RateLimiter::for('receipt-data-production', static fn (Request $request): array => [
            Limit::perMinute(10)->by('user:'.($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$request->ip()),
            Limit::perMinute(30)->by('ip:'.$request->ip()),
        ]);

        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'receipt-data');

        $this->commands([
            SubmitReceiptDataCommand::class,
            ProcessDueReceiptSubmissionsCommand::class,
            VerifySubmittedReceiptDaysCommand::class,
            CheckReceiptDeadlinesCommand::class,
            SaveProductionCredentialsCommand::class,
            ProductionReadinessCommand::class,
            ResolveReceiptConflictCommand::class,
            RevokeProductionCredentialsCommand::class,
        ]);
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command(ProcessDueReceiptSubmissionsCommand::NAME)->everyFiveMinutes()->withoutOverlapping();
            $schedule->command(VerifySubmittedReceiptDaysCommand::NAME)->dailyAt('06:30')->timezone('Europe/Budapest')->withoutOverlapping();
            $schedule->command(CheckReceiptDeadlinesCommand::NAME)->dailyAt('08:00')->timezone('Europe/Budapest')->withoutOverlapping();
        });
    }
}
