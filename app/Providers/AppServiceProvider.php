<?php

declare(strict_types=1);

namespace App\Providers;

use App\Authorization\ConfiguredPlatformAdministration;
use App\Deploy\ContractMigrationGate;
use App\Deploy\ContractPhase;
use App\ErrorReporting\ErrorEventBuilder;
use App\ErrorReporting\ErrorReporter;
use App\ErrorReporting\ErrorReportingDsn;
use App\Exceptions\ErrorReference;
use App\Health\Checks\DatabaseCheck;
use App\Health\Checks\MigrationsCheck;
use App\Health\Checks\QueueCheck;
use App\Health\Checks\RedisCheck;
use App\Health\Checks\StorageCheck;
use App\Health\ReadinessProbe;
use App\Logging\RedactSensitiveData;
use App\Monitoring\ExceptionCounter;
use App\Monitoring\HostStatusReader;
use App\Monitoring\InvoicingOperations;
use App\Monitoring\MetricsCollector;
use App\Monitoring\SchedulerHeartbeat;
use App\Preflight\PreflightRunner;
use App\Preflight\Sections\ApplicationSection;
use App\Preflight\Sections\BillingSection;
use App\Preflight\Sections\ChannelsSection;
use App\Preflight\Sections\InfrastructureSection;
use App\Preflight\Sections\IntegrationSection;
use App\Preflight\Sections\InvoicingOperationsSection;
use App\Preflight\Sections\InvoicingOwnSection;
use App\Preflight\Sections\LegalSection;
use App\Preflight\Sections\MailSection;
use App\Preflight\Sections\ReferenceDataSection;
use App\Preflight\Sections\StorageSection;
use App\Preflight\Storage\AppFilesProbe;
use App\Preflight\Storage\ObjectStoreProbe;
use App\Security\ProductionConfigurationGuard;
use App\Updates\UpdateManager;
use App\Updates\UpdateRequestWriter;
use App\Updates\UpdateStatusReader;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Authorization\PlatformAdministration;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Events\MigrationStarted;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use LoadTest\LoadTestServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(ErrorReference::class);
        $this->app->singleton(PlatformAdministration::class, ConfiguredPlatformAdministration::class);
        $this->app->singleton(ContractPhase::class);

        $this->app->bind(MetricsCollector::class, fn (Application $app): MetricsCollector => new MetricsCollector(
            $app->make(QueueManager::class),
            $app->make(SchedulerHeartbeat::class),
            $app->make(ExceptionCounter::class),
            array_values(array_map(strval(...), (array) config('monitoring.queues'))),
            (string) config('monitoring.version'),
            (int) config('monitoring.exception_window_minutes'),
            static fn (): InvoicingOperations => $app->make(InvoicingOperations::class),
        ));
        $this->app->bind(HostStatusReader::class, fn (): HostStatusReader => new HostStatusReader((string) config('monitoring.status_dir')));
        $this->app->bind(ExceptionCounter::class, fn (Application $app): ExceptionCounter => new ExceptionCounter($app->make(CacheRepository::class)));
        $this->app->bind(SchedulerHeartbeat::class, fn (Application $app): SchedulerHeartbeat => new SchedulerHeartbeat($app->make(CacheRepository::class)));

        $this->app->singleton(ErrorReporter::class, fn (Application $app): ErrorReporter => new ErrorReporter(
            ErrorReportingDsn::parse(config('error-reporting.dsn') === null ? null : (string) config('error-reporting.dsn')),
            new ErrorEventBuilder(
                RedactSensitiveData::redactor(),
                $app->make(ErrorReference::class),
                $app->make(TenantContext::class),
                (string) config('error-reporting.environment'),
                (string) config('error-reporting.release'),
                (string) config('app.key'),
                (int) config('error-reporting.max_message_length'),
                (int) config('error-reporting.max_frames'),
                base_path(),
            ),
            $app->make(HttpFactory::class),
            $app->make(CacheRepository::class),
            (float) config('error-reporting.sample_rate'),
            (int) config('error-reporting.dedupe_seconds'),
            (int) config('error-reporting.timeout'),
        ));

        $this->app->singleton(UpdateStatusReader::class, fn (): UpdateStatusReader => new UpdateStatusReader(
            (string) config('updates.status_dir'),
            (int) config('updates.agent_stale_after'),
        ));
        $this->app->singleton(UpdateRequestWriter::class, fn (): UpdateRequestWriter => new UpdateRequestWriter(
            (string) config('updates.inbox_dir'),
            config('updates.signing_key') === null ? null : (string) config('updates.signing_key'),
            (int) config('updates.request_ttl'),
        ));
        $this->app->bind(UpdateManager::class, fn (Application $app): UpdateManager => new UpdateManager(
            $app->make(UpdateStatusReader::class),
            $app->make(UpdateRequestWriter::class),
            $app->make(AuditLog::class),
            $app->make('cache.store'),
            (string) config('updates.version'),
            (int) config('updates.pending_ttl'),
            (int) config('updates.request_ttl'),
        ));

        $this->app->bind(ReadinessProbe::class, fn (Application $app): ReadinessProbe => new ReadinessProbe([
            $app->make(DatabaseCheck::class),
            $app->make(RedisCheck::class),
            $app->make(StorageCheck::class),
            $app->make(MigrationsCheck::class),
            $app->make(QueueCheck::class),
        ]));

        $this->app->bind(AppFilesProbe::class, ObjectStoreProbe::class);

        $this->app->bind(PreflightRunner::class, fn (Application $app): PreflightRunner => new PreflightRunner([
            $app->make(ApplicationSection::class),
            $app->make(InfrastructureSection::class),
            $app->make(StorageSection::class),
            $app->make(MailSection::class),
            $app->make(LegalSection::class),
            $app->make(BillingSection::class),
            $app->make(IntegrationSection::class),
            $app->make(ReferenceDataSection::class),
            $app->make(ChannelsSection::class),
            $app->make(InvoicingOwnSection::class),
            $app->make(InvoicingOperationsSection::class),
        ]));

        if ($this->app->environment('loadtest') && class_exists(LoadTestServiceProvider::class)) {
            $this->app->register(LoadTestServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ProductionConfigurationGuard::check($this->app);

        /** @var list<string> $trustedProxies */
        $trustedProxies = config('health.trusted_proxies');
        TrustProxies::at($trustedProxies);

        Event::listen(MigrationStarted::class, ContractMigrationGate::class);

        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
