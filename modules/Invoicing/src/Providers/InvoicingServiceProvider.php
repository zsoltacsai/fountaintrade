<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Providers;

use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Core\Contracts\Onboarding\OnboardingStep;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordAnonymizer;
use FountainTrade\Core\Contracts\Privacy\PersonalDataEraser;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSource;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Core\Events\MailDeliveryStatusChanged;
use FountainTrade\Invoicing\Console\ArchiveMissingInvoicePdfs;
use FountainTrade\Invoicing\Console\BackfillInvoiceMoney;
use FountainTrade\Invoicing\Console\ExportTenantInvoicePdfs;
use FountainTrade\Invoicing\Console\PruneExpiredInvoicePdfs;
use FountainTrade\Invoicing\Console\PruneExpiredTenantInvoicePdfs;
use FountainTrade\Invoicing\Console\PruneInvoiceDeliveries;
use FountainTrade\Invoicing\Console\ReconcileInvoiceDeliveries;
use FountainTrade\Invoicing\Console\ResolveUncertainInvoiceCommand;
use FountainTrade\Invoicing\Console\SetInvoiceLegalHold;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\Invoicing\Contracts\Country\VatTreatmentCatalog;
use FountainTrade\Invoicing\Contracts\ExternalDraftInvoices;
use FountainTrade\Invoicing\Contracts\InvoiceDirectory;
use FountainTrade\Invoicing\Contracts\InvoicePdfStore;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceReportSource;
use FountainTrade\Invoicing\Contracts\LegacyProviderPolicy;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\Invoicing\Contracts\Operations\DeliveryHealth;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiAccess;
use FountainTrade\Invoicing\Delivery\EloquentDeliveryHealth;
use FountainTrade\Invoicing\Events\InvoiceDeleted;
use FountainTrade\Invoicing\Events\InvoiceDrafted;
use FountainTrade\Invoicing\Events\InvoiceIssued;
use FountainTrade\Invoicing\Events\InvoiceProviderSelected;
use FountainTrade\Invoicing\Events\InvoiceUpdated;
use FountainTrade\Invoicing\Events\NavTechnicalUserCredentialsChanged;
use FountainTrade\Invoicing\Http\Middleware\EnsureProviderIsVisible;
use FountainTrade\Invoicing\Invoices\ArchivedInvoicePdfStore;
use FountainTrade\Invoicing\Invoices\ConfiguredInvoiceProviderRegistry;
use FountainTrade\Invoicing\Invoices\EloquentExternalDraftInvoices;
use FountainTrade\Invoicing\Invoices\EloquentInvoiceDirectory;
use FountainTrade\Invoicing\Invoices\EloquentInvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Invoices\EloquentInvoiceReportSource;
use FountainTrade\Invoicing\Invoices\EloquentNavTechnicalUserSettingsDirectory;
use FountainTrade\Invoicing\Invoices\FeatureLegacyProviderPolicy;
use FountainTrade\Invoicing\Invoices\ResolverVatTreatmentCatalog;
use FountainTrade\Invoicing\Invoices\TaggedInvoiceCountryProfileRegistry;
use FountainTrade\Invoicing\Listeners\ApplyMailDeliveryStatus;
use FountainTrade\Invoicing\Listeners\RecordInvoiceAudit;
use FountainTrade\Invoicing\Listeners\RecordNavCredentialsAudit;
use FountainTrade\Invoicing\Listeners\RecordProviderSelectionAudit;
use FountainTrade\Invoicing\Onboarding\InvoicingModeStep;
use FountainTrade\Invoicing\Privacy\ExpiredInvoiceAnonymizer;
use FountainTrade\Invoicing\Privacy\InvoiceBuyerPersonalDataEraser;
use FountainTrade\Invoicing\Privacy\InvoiceBuyerPersonalDataSource;
use FountainTrade\Invoicing\Privacy\InvoiceCustomerReferenceGuard;
use FountainTrade\Invoicing\Privacy\InvoicingTenantData;
use FountainTrade\Invoicing\PrivateApi\Console\ListPrivateApiGrants;
use FountainTrade\Invoicing\PrivateApi\Console\PrunePrivateApiCalls;
use FountainTrade\Invoicing\PrivateApi\Console\RevokePrivateApiGrants;
use FountainTrade\Invoicing\PrivateApi\EloquentPrivateApiAccess;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class InvoicingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/invoicing.php', 'invoicing');
        $this->app->singleton(InvoiceDirectory::class, EloquentInvoiceDirectory::class);
        $this->app->singleton(InvoiceReportSource::class, EloquentInvoiceReportSource::class);
        $this->app->bind(ExternalDraftInvoices::class, EloquentExternalDraftInvoices::class);
        $this->app->scoped(LegacyProviderPolicy::class, FeatureLegacyProviderPolicy::class);
        $this->app->scoped(InvoiceProviderRegistry::class, ConfiguredInvoiceProviderRegistry::class);
        $this->app->singleton(InvoiceCountryProfileRegistry::class, TaggedInvoiceCountryProfileRegistry::class);
        $this->app->singleton(VatTreatmentCatalog::class, ResolverVatTreatmentCatalog::class);
        $this->app->bind(InvoicePdfStore::class, ArchivedInvoicePdfStore::class);
        $this->app->bind(DeliveryHealth::class, EloquentDeliveryHealth::class);
        $this->app->scoped(InvoiceProviderSettingsDirectory::class, EloquentInvoiceProviderSettingsDirectory::class);
        $this->app->scoped(NavTechnicalUserSettingsDirectory::class, EloquentNavTechnicalUserSettingsDirectory::class);
        $this->app->scoped(PrivateApiAccess::class, EloquentPrivateApiAccess::class);
        $this->app->tag([InvoiceBuyerPersonalDataSource::class], PersonalDataSource::TAG);
        $this->app->tag([InvoiceBuyerPersonalDataEraser::class], PersonalDataEraser::TAG);
        $this->app->tag([InvoiceCustomerReferenceGuard::class], ImportRevertGuard::TAG);
        $this->app->tag([InvoicingTenantData::class], TenantDataEraser::ERASER_TAG);
        $this->app->tag([InvoicingTenantData::class], TenantPersonalDataSource::SOURCE_TAG);
        $this->app->tag([InvoicingModeStep::class], OnboardingStep::TAG);
        $this->app->tag([ExpiredInvoiceAnonymizer::class], ExpiredRecordAnonymizer::TAG);
        $this->registerDeployStep(BackfillInvoiceMoney::NAME);
    }

    public function boot(): void
    {
        RateLimiter::for('invoicing-provider-calls', static fn (Request $request): array => [
            Limit::perMinute(20)->by('user:'.($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$request->ip()),
            Limit::perMinute(120)->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('invoicing-delivery', static fn (Request $request): array => [
            Limit::perMinute(10)->by('user:'.($request->user()?->getAuthIdentifier() ?? 'guest').'|'.$request->ip()),
            Limit::perMinute(60)->by('ip:'.$request->ip()),
        ]);

        $this->app->make(Router::class)->aliasMiddleware(EnsureProviderIsVisible::ALIAS, EnsureProviderIsVisible::class);
        $this->app->booted(static fn (Application $app): array => $app->make(InvoiceCountryProfileRegistry::class)->all());
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/private-api.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'invoicing');
        $this->loadViewsFrom(dirname(__DIR__, 2).'/resources/views', 'invoicing');

        Event::listen([
            InvoiceDrafted::class,
            InvoiceIssued::class,
            InvoiceUpdated::class,
            InvoiceDeleted::class,
        ], RecordInvoiceAudit::class);
        Event::listen(InvoiceProviderSelected::class, RecordProviderSelectionAudit::class);
        Event::listen(MailDeliveryStatusChanged::class, ApplyMailDeliveryStatus::class);
        Event::listen(NavTechnicalUserCredentialsChanged::class, RecordNavCredentialsAudit::class);

        $this->commands([
            PrunePrivateApiCalls::class,
            ListPrivateApiGrants::class,
            RevokePrivateApiGrants::class,
            PruneExpiredInvoicePdfs::class,
            PruneExpiredTenantInvoicePdfs::class,
            ExportTenantInvoicePdfs::class,
            SetInvoiceLegalHold::class,
            BackfillInvoiceMoney::class,
            ArchiveMissingInvoicePdfs::class,
            ResolveUncertainInvoiceCommand::class,
            PruneInvoiceDeliveries::class,
            ReconcileInvoiceDeliveries::class,
        ]);
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command(PrunePrivateApiCalls::NAME)->daily();
            $schedule->command(PruneExpiredInvoicePdfs::NAME)->daily();
            $schedule->command(PruneExpiredTenantInvoicePdfs::NAME)->daily();
            $schedule->command(PruneInvoiceDeliveries::NAME)->daily();
            $schedule->command(ReconcileInvoiceDeliveries::NAME)->everyFiveMinutes()->withoutOverlapping();
            $schedule->command(ArchiveMissingInvoicePdfs::NAME)->everyFifteenMinutes()->withoutOverlapping();
        });
    }

    private function registerDeployStep(string $command): void
    {
        $commands = config('deploy.expand_commands', []);

        if (is_array($commands) && ! in_array($command, $commands, true)) {
            config(['deploy.expand_commands' => [...$commands, $command]]);
        }
    }
}
