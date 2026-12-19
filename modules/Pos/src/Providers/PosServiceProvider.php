<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Providers;

use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Core\Contracts\Onboarding\OnboardingStep;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordAnonymizer;
use FountainTrade\Core\Contracts\Privacy\PersonalDataEraser;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSource;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Inventory\Contracts\LocationReferenceGuard;
use FountainTrade\Inventory\Contracts\TableLocationReferenceGuard;
use FountainTrade\Pos\Closings\EloquentDailyClosingDirectory;
use FountainTrade\Pos\Closings\NeverSubmittedDays;
use FountainTrade\Pos\Console\ScrubConflictReceiptEmails;
use FountainTrade\Pos\Contracts\DailyClosingDirectory;
use FountainTrade\Pos\Contracts\ReturnDirectory;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\Pos\Contracts\SaleReportSource;
use FountainTrade\Pos\Contracts\SubmittedDayLookup;
use FountainTrade\Pos\Events\DailyClosingCreated;
use FountainTrade\Pos\Events\SaleCompleted;
use FountainTrade\Pos\Events\SaleReturned;
use FountainTrade\Pos\Import\SaleReferenceGuard;
use FountainTrade\Pos\Listeners\RecordPosAudit;
use FountainTrade\Pos\Onboarding\ReceiptTypeStep;
use FountainTrade\Pos\Privacy\ExpiredSaleAnonymizer;
use FountainTrade\Pos\Privacy\SalePersonalDataEraser;
use FountainTrade\Pos\Privacy\SalePersonalDataSource;
use FountainTrade\Pos\Privacy\SaleTenantData;
use FountainTrade\Pos\Returns\EloquentReturnDirectory;
use FountainTrade\Pos\Sales\EloquentSaleDirectory;
use FountainTrade\Pos\Sales\EloquentSaleReportSource;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class PosServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped('pos.location-references', fn (): TableLocationReferenceGuard => new TableLocationReferenceGuard($this->app->make(TenantContext::class), ['pos_sales.location_id', 'pos_returns.location_id', 'pos_daily_closings.location_id', 'pos_devices.location_id', 'pos_offline_conflicts.location_id']));
        $this->app->tag(['pos.location-references'], LocationReferenceGuard::TAG);
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/pos.php', 'pos');
        $this->app->singleton(SaleDirectory::class, EloquentSaleDirectory::class);
        $this->app->singleton(SaleReportSource::class, EloquentSaleReportSource::class);
        $this->app->singleton(ReturnDirectory::class, EloquentReturnDirectory::class);
        $this->app->singleton(DailyClosingDirectory::class, EloquentDailyClosingDirectory::class);
        $this->app->bindIf(SubmittedDayLookup::class, NeverSubmittedDays::class);
        $this->app->tag([SaleReferenceGuard::class], ImportRevertGuard::TAG);
        $this->app->tag([SalePersonalDataSource::class], PersonalDataSource::TAG);
        $this->app->tag([SalePersonalDataEraser::class], PersonalDataEraser::TAG);
        $this->app->tag([SaleTenantData::class], TenantDataEraser::ERASER_TAG);
        $this->app->tag([SaleTenantData::class], TenantPersonalDataSource::SOURCE_TAG);
        $this->app->tag([ExpiredSaleAnonymizer::class], ExpiredRecordAnonymizer::TAG);
        $this->app->tag([ReceiptTypeStep::class], OnboardingStep::TAG);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/api.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadViewsFrom(dirname(__DIR__, 2).'/resources/views', 'pos');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'pos');
        $this->commands([ScrubConflictReceiptEmails::class]);
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command(ScrubConflictReceiptEmails::NAME)->daily();
        });

        RateLimiter::for('pos-pair', static fn (Request $request): Limit => Limit::perMinute(5)->by('pos-pair:'.$request->ip()));
        RateLimiter::for('pos-receipt-email', static fn (Request $request): Limit => Limit::perMinute(20)->by('pos-receipt-email:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('pos-lookup', static fn (Request $request): Limit => Limit::perMinute(240)->by('pos-lookup:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        RateLimiter::for('pos-api', static fn (Request $request): array => [
            Limit::perMinute(300)->by('pos-api:'.hash('sha256', (string) ($request->bearerToken() ?? $request->ip()))),
            Limit::perMinute(1500)->by('pos-api-ip:'.$request->ip()),
        ]);

        Event::listen([
            SaleCompleted::class,
            SaleReturned::class,
            DailyClosingCreated::class,
        ], RecordPosAudit::class);
    }
}
