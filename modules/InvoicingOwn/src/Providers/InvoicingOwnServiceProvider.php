<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Providers;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use FountainTrade\Invoicing\Contracts\Country\OpenTaxReports;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingStatusDirectory;
use FountainTrade\Invoicing\Events\NavTechnicalUserCredentialsChanged;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Console\CheckReportingDeadlines;
use FountainTrade\InvoicingOwn\Console\CompleteOwnPdfs;
use FountainTrade\InvoicingOwn\Console\ProcessTaxReports;
use FountainTrade\InvoicingOwn\Console\PruneOwnExports;
use FountainTrade\InvoicingOwn\Console\PruneOwnPdfStaging;
use FountainTrade\InvoicingOwn\Console\ReleaseHaltedReports;
use FountainTrade\InvoicingOwn\Console\VerifyOwnDocuments;
use FountainTrade\InvoicingOwn\Contracts\IssuanceDeadlineHealth;
use FountainTrade\InvoicingOwn\Contracts\OwnOperations;
use FountainTrade\InvoicingOwn\Deadlines\EloquentIssuanceDeadlineHealth;
use FountainTrade\InvoicingOwn\Deadlines\IssuanceBlock;
use FountainTrade\InvoicingOwn\Documents\IssueOwnDocument;
use FountainTrade\InvoicingOwn\Documents\OwnDocumentWriter;
use FountainTrade\InvoicingOwn\Lifecycle\OwnInvoicingDataPurger;
use FountainTrade\InvoicingOwn\Listeners\ReleaseHaltedTaxReports;
use FountainTrade\InvoicingOwn\Numbering\OwnSeriesManager;
use FountainTrade\InvoicingOwn\Operations\EloquentOwnOperations;
use FountainTrade\InvoicingOwn\Pdf\DompdfRenderer;
use FountainTrade\InvoicingOwn\Pdf\PdfRenderer;
use FountainTrade\InvoicingOwn\Quota\EloquentIssuedDocumentCounter;
use FountainTrade\InvoicingOwn\Quota\IssuedDocumentCounter;
use FountainTrade\InvoicingOwn\Quota\OwnInvoiceQuota;
use FountainTrade\InvoicingOwn\Reporting\EloquentOpenTaxReports;
use FountainTrade\InvoicingOwn\Reporting\EloquentTaxReportingStatusDirectory;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class InvoicingOwnServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/invoicing-own.php', 'invoicing-own');
        $this->app->scoped(OwnInvoicerActivation::class);
        $this->app->scoped(OwnInvoiceQuota::class);
        $this->app->scoped(IssuanceBlock::class);
        $this->app->bind(IssuanceDeadlineHealth::class, EloquentIssuanceDeadlineHealth::class);
        $this->app->bind(OwnOperations::class, EloquentOwnOperations::class);
        $this->app->scoped(OwnInvoiceProvider::class);
        $this->app->scoped(OwnSeriesManager::class);
        $this->app->scoped(OwnDocumentWriter::class);
        $this->app->scoped(IssueOwnDocument::class);
        $this->app->bind(IssuedDocumentCounter::class, EloquentIssuedDocumentCounter::class);
        $this->app->bind(PdfRenderer::class, DompdfRenderer::class);
        $this->app->bind(TaxReportingStatusDirectory::class, EloquentTaxReportingStatusDirectory::class);
        $this->app->bind(OpenTaxReports::class, EloquentOpenTaxReports::class);
        $this->app->tag([OwnInvoicingDataPurger::class], TenantDataPurger::TAG);
    }

    public function boot(): void
    {
        if (config('invoicing-own.issuance_enabled') === true) {
            config(['invoicing.providers.own' => OwnInvoiceProvider::class]);
        }

        RateLimiter::for('invoicing-own-manage', static fn (Request $request): array => [
            Limit::perMinute(10)->by('user:'.($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$request->ip()),
            Limit::perMinute(60)->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('invoicing-own-export', static fn (Request $request): array => [
            Limit::perMinute(10)->by('user:'.($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$request->ip()),
            Limit::perMinute(60)->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('invoicing-own-preview', static fn (Request $request): array => [
            Limit::perMinute(20)->by('user:'.($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$request->ip()),
            Limit::perMinute(120)->by('ip:'.$request->ip()),
        ]);

        if ($this->app->runningInConsole()) {
            $this->commands([VerifyOwnDocuments::class, CompleteOwnPdfs::class, ProcessTaxReports::class, PruneOwnExports::class, PruneOwnPdfStaging::class, CheckReportingDeadlines::class, ReleaseHaltedReports::class]);
        }

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command(CompleteOwnPdfs::NAME)->everyFiveMinutes()->withoutOverlapping(10);
            $schedule->command(ProcessTaxReports::NAME)->everyMinute()->withoutOverlapping(5);
            $schedule->command(CheckReportingDeadlines::NAME)->everyFiveMinutes()->withoutOverlapping(10);
            $schedule->command(PruneOwnExports::NAME)->dailyAt('03:30')->withoutOverlapping(30);
            $schedule->command(PruneOwnPdfStaging::NAME)->dailyAt('03:45')->withoutOverlapping(30);
        });

        Event::listen(NavTechnicalUserCredentialsChanged::class, ReleaseHaltedTaxReports::class);

        $this->loadViewsFrom(dirname(__DIR__, 2).'/resources/views', 'invoicing-own');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'invoicing-own');
    }
}
