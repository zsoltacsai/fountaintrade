<?php

declare(strict_types=1);

namespace FountainTrade\Core\Providers;

use App\Models\User;
use FountainTrade\Core\Audit\AuditContextSanitizer;
use FountainTrade\Core\Audit\AuditLogger;
use FountainTrade\Core\Authorization\NoPlatformAdministration;
use FountainTrade\Core\Authorization\PermissionCatalog;
use FountainTrade\Core\Authorization\TenantPermissionResolver;
use FountainTrade\Core\Authorization\TwoFactorRequirementResolver;
use FountainTrade\Core\Calendar\HungarianNameDays;
use FountainTrade\Core\Console\Commands\AnonymizeExpiredRecords;
use FountainTrade\Core\Console\Commands\BackfillTenantPlans;
use FountainTrade\Core\Console\Commands\CheckTranslations;
use FountainTrade\Core\Console\Commands\DisableFeatureFlag;
use FountainTrade\Core\Console\Commands\EnableFeatureFlag;
use FountainTrade\Core\Console\Commands\FinalizeDeletedTenants;
use FountainTrade\Core\Console\Commands\ListFeatureFlags;
use FountainTrade\Core\Console\Commands\PruneAuditLogs;
use FountainTrade\Core\Console\Commands\PruneConsentLogs;
use FountainTrade\Core\Console\Commands\PruneInvitations;
use FountainTrade\Core\Console\Commands\PruneNotifications;
use FountainTrade\Core\Console\Commands\PrunePermissions;
use FountainTrade\Core\Console\Commands\PruneTenantExports;
use FountainTrade\Core\Console\Commands\PruneUnverifiedRegistrations;
use FountainTrade\Core\Console\Commands\PurgeDeletedTenants;
use FountainTrade\Core\Console\Commands\PurgeFeatureFlags;
use FountainTrade\Core\Console\Commands\RemindPrivacyDeadlines;
use FountainTrade\Core\Console\Commands\ReportRetention;
use FountainTrade\Core\Console\Commands\SeedPlans;
use FountainTrade\Core\Console\Commands\SeedReferenceData;
use FountainTrade\Core\Console\Commands\SyncPermissions;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Audit\AuditLogReader;
use FountainTrade\Core\Contracts\Authorization\PlatformAdministration;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Authorization\TwoFactorRequirement;
use FountainTrade\Core\Contracts\Calendar\NameDays;
use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Entitlements\QuotaGate;
use FountainTrade\Core\Contracts\Features\FeatureChangeGuard;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Features\ManagesFeatureFlags;
use FountainTrade\Core\Contracts\I18n\IntlFormatter;
use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use FountainTrade\Core\Contracts\I18n\LocaleResolver;
use FountainTrade\Core\Contracts\I18n\TranslationCatalog;
use FountainTrade\Core\Contracts\Legal\DataProcessingAgreement;
use FountainTrade\Core\Contracts\Legal\DpaAcceptances;
use FountainTrade\Core\Contracts\Legal\LegalDocuments;
use FountainTrade\Core\Contracts\Legal\TenantPrivacyTemplates;
use FountainTrade\Core\Contracts\Mail\MailDeliveryEvents;
use FountainTrade\Core\Contracts\Mail\MailSuppressions;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Core\Contracts\Notifications\NotificationInbox;
use FountainTrade\Core\Contracts\Onboarding\OnboardingProgress;
use FountainTrade\Core\Contracts\Onboarding\OnboardingStep;
use FountainTrade\Core\Contracts\Privacy\ConsentLog;
use FountainTrade\Core\Contracts\Privacy\ConsentState;
use FountainTrade\Core\Contracts\Privacy\CookieRegistry;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordRetention;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessLog;
use FountainTrade\Core\Contracts\Privacy\PersonalDataExportRenderer;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubjectRights;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimes;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequests;
use FountainTrade\Core\Contracts\Privacy\RetentionPolicy;
use FountainTrade\Core\Contracts\Privacy\RetentionRuleSource;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantFinalization;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycle;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TaxpayerLookup;
use FountainTrade\Core\Contracts\Tenancy\TenantAccess;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurge;
use FountainTrade\Core\Contracts\Tenancy\TenantDefaultCountry;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfileDirectory;
use FountainTrade\Core\Contracts\Tenancy\TenantOwners;
use FountainTrade\Core\Contracts\Tenancy\TenantRegistration;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Core\Contracts\Vat\VatCalculator;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Countries\EloquentCountryRepository;
use FountainTrade\Core\Entitlements\EloquentPlanRepository;
use FountainTrade\Core\Entitlements\EntitlementCache;
use FountainTrade\Core\Entitlements\EntitlementService;
use FountainTrade\Core\Entitlements\TenantQuotaGate;
use FountainTrade\Core\Events\FeatureFlagChanged;
use FountainTrade\Core\Events\PlanChanged;
use FountainTrade\Core\Events\RoleAssigned;
use FountainTrade\Core\Events\RoleRevoked;
use FountainTrade\Core\Events\TenantAccessModeChanged;
use FountainTrade\Core\Events\TenantCreated;
use FountainTrade\Core\Events\TenantEntitlementOverridden;
use FountainTrade\Core\Events\TenantInvitationAccepted;
use FountainTrade\Core\Events\TenantInvitationCreated;
use FountainTrade\Core\Events\TenantInvitationResent;
use FountainTrade\Core\Events\TenantInvitationRevoked;
use FountainTrade\Core\Events\TenantModuleEntitlementChanged;
use FountainTrade\Core\Events\TenantProfileUpdated;
use FountainTrade\Core\Events\TenantSwitched;
use FountainTrade\Core\Events\TwoFactorLockedOut;
use FountainTrade\Core\Events\TwoFactorRecoveryCodeUsed;
use FountainTrade\Core\Events\TwoFactorReset;
use FountainTrade\Core\Features\FeatureCatalog;
use FountainTrade\Core\Features\FeatureChangeGuards;
use FountainTrade\Core\Features\FeatureFlagService;
use FountainTrade\Core\Features\FeatureValueRepository;
use FountainTrade\Core\Http\Middleware\EnsureEntitled;
use FountainTrade\Core\Http\Middleware\EnsureFeatureIsActive;
use FountainTrade\Core\Http\Middleware\EnsureTenantIsSelected;
use FountainTrade\Core\Http\Middleware\RequireTwoFactor;
use FountainTrade\Core\Http\Middleware\ResolveSelectedTenant;
use FountainTrade\Core\I18n\ConfigLocaleRegistry;
use FountainTrade\Core\I18n\FileTranslationCatalog;
use FountainTrade\Core\I18n\PhpIntlFormatter;
use FountainTrade\Core\I18n\RequestLocaleResolver;
use FountainTrade\Core\Legal\DatabaseDpaAcceptances;
use FountainTrade\Core\Legal\MarkdownLegalDocuments;
use FountainTrade\Core\Legal\TenantDataProcessingAgreement;
use FountainTrade\Core\Legal\TenantPrivacyTemplateDocuments;
use FountainTrade\Core\Listeners\ClearRegistrationExpiry;
use FountainTrade\Core\Listeners\LogFeatureFlagChange;
use FountainTrade\Core\Listeners\RecordAuditEvent;
use FountainTrade\Core\Listeners\RecordAuthenticationEvent;
use FountainTrade\Core\Listeners\SendTenantWelcomeNotification;
use FountainTrade\Core\Mail\MailAddressHasher;
use FountainTrade\Core\Mail\MailDeliveryRecorder;
use FountainTrade\Core\Models\Addon;
use FountainTrade\Core\Models\Country;
use FountainTrade\Core\Models\Plan;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantEntitlement;
use FountainTrade\Core\Models\TenantInvitation;
use FountainTrade\Core\Models\TenantModule;
use FountainTrade\Core\Models\TenantUser;
use FountainTrade\Core\Notifications\DatabaseNotificationInbox;
use FountainTrade\Core\Notifications\NotificationService;
use FountainTrade\Core\Onboarding\CompanyDetailsStep;
use FountainTrade\Core\Onboarding\OnboardingWizard;
use FountainTrade\Core\Onboarding\RegionStep;
use FountainTrade\Core\Policies\TenantInvitationPolicy;
use FountainTrade\Core\Privacy\AuditPersonalDataAccessLog;
use FountainTrade\Core\Privacy\ChunkedDeleter;
use FountainTrade\Core\Privacy\ConfigCookieRegistry;
use FountainTrade\Core\Privacy\ConfigPrivacyRegimes;
use FountainTrade\Core\Privacy\ConfigRetentionRuleSource;
use FountainTrade\Core\Privacy\CookieConsentState;
use FountainTrade\Core\Privacy\CoreTenantData;
use FountainTrade\Core\Privacy\DatabaseConsentLog;
use FountainTrade\Core\Privacy\DatabasePrivacyRequests;
use FountainTrade\Core\Privacy\DatabaseTenantFinalization;
use FountainTrade\Core\Privacy\DatabaseTenantLifecycle;
use FountainTrade\Core\Privacy\JsonCsvPersonalDataExportRenderer;
use FountainTrade\Core\Privacy\PrivacyDeadlineReminders;
use FountainTrade\Core\Privacy\TaggedExpiredRecordRetention;
use FountainTrade\Core\Privacy\TaggedPersonalDataSubjectRights;
use FountainTrade\Core\Privacy\TaggedRetentionPolicy;
use FountainTrade\Core\Registration\EmailVerificationDeadline;
use FountainTrade\Core\Registration\NavTaxpayerLookup;
use FountainTrade\Core\Registration\TenantRegistrationService;
use FountainTrade\Core\Tenancy\CurrentTenantContext;
use FountainTrade\Core\Tenancy\EloquentTenantDirectory;
use FountainTrade\Core\Tenancy\EloquentTenantInvoiceProfileDirectory;
use FountainTrade\Core\Tenancy\ProfileTenantTimezone;
use FountainTrade\Core\Tenancy\RoleBasedTenantOwners;
use FountainTrade\Core\Tenancy\SettingsTenantDefaultCountry;
use FountainTrade\Core\Tenancy\TaggedTenantDataPurge;
use FountainTrade\Core\Tenancy\TenantAccessManager;
use FountainTrade\Core\Tenancy\TenantQueuePayloadHook;
use FountainTrade\Core\Tenancy\TenantQueuePropagator;
use FountainTrade\Core\Tenancy\TenantSelector;
use FountainTrade\Core\Vat\EloquentVatRateResolver;
use FountainTrade\Core\Vat\VatCalculatorService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\Verified;
use Illuminate\Cache\CacheManager;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Inertia\Inertia;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use LogicException;
use Spatie\Permission\PermissionRegistrar;

final class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/features.php', 'features');
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/entitlements.php', 'entitlements');
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/tenancy.php', 'core_tenancy');
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/audit.php', 'core_audit');
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/privacy.php', 'core_privacy');
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/privacy-regimes.php', 'core_privacy_regimes');
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/retention.php', 'core_retention');

        $this->app->scoped(CurrentTenantContext::class);
        $this->app->bindIf(TenantContext::class, fn (): TenantContext => $this->app->make(CurrentTenantContext::class));
        $this->app->bindIf(ManagesTenantContext::class, fn (): ManagesTenantContext => $this->app->make(CurrentTenantContext::class));
        $this->app->singleton(TenantQueuePropagator::class);
        $this->app->singleton(FeatureCatalog::class);

        $this->app->scoped(FeatureValueRepository::class, function (): FeatureValueRepository {
            $store = config('features.cache_store');

            return new FeatureValueRepository(
                database: $this->app->make(DatabaseManager::class)->connection(),
                cache: $this->app->make(CacheManager::class)->store(is_string($store) ? $store : null),
                ttl: max(1, (int) (is_numeric($ttl = config('features.cache_ttl')) ? $ttl : 300)),
                prefix: is_string($prefix = config('features.cache_prefix')) ? $prefix : 'core:features:',
            );
        });

        $this->app->singleton(FeatureChangeGuards::class, fn (): FeatureChangeGuards => new FeatureChangeGuards(fn (): iterable => $this->app->tagged(FeatureChangeGuard::TAG)));
        $this->app->scoped(FeatureFlagService::class);
        $this->app->alias(FeatureFlagService::class, FeatureFlags::class);
        $this->app->alias(FeatureFlagService::class, ManagesFeatureFlags::class);

        $this->app->singleton(CountryRepository::class, EloquentCountryRepository::class);
        $this->app->singleton(PlanRepository::class, EloquentPlanRepository::class);
        $this->app->singleton(VatRateResolver::class, EloquentVatRateResolver::class);
        $this->app->singleton(VatCalculator::class, VatCalculatorService::class);
        $this->app->singleton(LocaleRegistry::class, ConfigLocaleRegistry::class);
        $this->app->singleton(IntlFormatter::class, PhpIntlFormatter::class);
        $this->app->singleton(TranslationCatalog::class, FileTranslationCatalog::class);
        $this->app->scoped(LocaleResolver::class, RequestLocaleResolver::class);
        $this->app->singleton(TaxpayerLookup::class, NavTaxpayerLookup::class);
        $this->app->scoped(TenantRegistration::class, TenantRegistrationService::class);
        $this->app->singleton(NameDays::class, HungarianNameDays::class);

        $this->app->singleton(AuditContextSanitizer::class);
        $this->app->singleton(AuditLog::class, AuditLogger::class);
        $this->app->singleton(AuditLogReader::class, AuditLogger::class);
        $this->app->scoped(ConsentLog::class, DatabaseConsentLog::class);
        $this->app->scoped(PersonalDataAccessLog::class, AuditPersonalDataAccessLog::class);
        $this->app->scoped(ConsentState::class, CookieConsentState::class);
        $this->app->singleton(CookieRegistry::class, ConfigCookieRegistry::class);
        $this->app->scoped(PrivacyRegimes::class, ConfigPrivacyRegimes::class);
        $this->app->scoped(DataProcessingAgreement::class, TenantDataProcessingAgreement::class);
        $this->app->scoped(DpaAcceptances::class, DatabaseDpaAcceptances::class);
        $this->app->scoped(TenantPrivacyTemplates::class, TenantPrivacyTemplateDocuments::class);
        $this->app->singleton(ChunkedDeleter::class);
        $this->app->tag([ConfigRetentionRuleSource::class], RetentionRuleSource::TAG);
        $this->app->tag([CompanyDetailsStep::class, RegionStep::class], OnboardingStep::TAG);
        $this->app->bind(OnboardingProgress::class, OnboardingWizard::class);
        $this->app->scoped(RetentionPolicy::class, TaggedRetentionPolicy::class);
        $this->app->scoped(PrivacyRequests::class, DatabasePrivacyRequests::class);
        $this->app->scoped(PersonalDataSubjectRights::class, TaggedPersonalDataSubjectRights::class);
        $this->app->singleton(PersonalDataExportRenderer::class, JsonCsvPersonalDataExportRenderer::class);
        $this->app->scoped(TenantLifecycle::class, DatabaseTenantLifecycle::class);
        $this->app->scoped(ExpiredRecordRetention::class, TaggedExpiredRecordRetention::class);
        $this->app->scoped(TenantFinalization::class, DatabaseTenantFinalization::class);
        $this->app->scoped(PrivacyDeadlineReminders::class);
        $this->app->singleton(CoreTenantData::class);
        $this->app->tag([CoreTenantData::class], TenantPersonalDataSource::SOURCE_TAG);
        $this->app->tag([CoreTenantData::class], TenantDataEraser::ERASER_TAG);
        $this->app->singleton(LegalDocuments::class, MarkdownLegalDocuments::class);
        $this->app->singleton(TenantDirectory::class, EloquentTenantDirectory::class);
        $this->app->singleton(TenantDataPurge::class, TaggedTenantDataPurge::class);
        $this->app->singleton(MailAddressHasher::class);
        $this->app->singleton(MailDeliveryRecorder::class);
        $this->app->singleton(MailDeliveryEvents::class, MailDeliveryRecorder::class);
        $this->app->singleton(MailSuppressions::class, MailDeliveryRecorder::class);
        $this->app->scoped(TenantAccess::class, TenantAccessManager::class);
        $this->app->scoped(TenantOwners::class, RoleBasedTenantOwners::class);
        $this->app->scoped(TenantInvoiceProfileDirectory::class, EloquentTenantInvoiceProfileDirectory::class);
        $this->app->scoped(TenantTimezone::class, ProfileTenantTimezone::class);
        $this->app->scoped(TenantDefaultCountry::class, SettingsTenantDefaultCountry::class);
        $this->app->scoped(NotificationCenter::class, NotificationService::class);
        $this->app->scoped(NotificationInbox::class, DatabaseNotificationInbox::class);

        $this->registerDeployStep($this->app->make(ConfigRepository::class), 'deploy.expand_commands', SeedReferenceData::NAME);
        $this->registerEntitlementServices();
        $this->registerPermissionServices();
    }

    private function registerEntitlementServices(): void
    {
        $config = $this->app->make(ConfigRepository::class);
        $this->registerDeployStep($config, 'deploy.expand_commands', SeedPlans::NAME);
        $this->registerDeployStep($config, 'deploy.expand_commands', BackfillTenantPlans::NAME);

        $this->app->scoped(EntitlementCache::class, function (): EntitlementCache {
            $store = config('entitlements.cache_store');

            return new EntitlementCache(
                database: $this->app->make(DatabaseManager::class)->connection(),
                cache: $this->app->make(CacheManager::class)->store(is_string($store) ? $store : null),
                ttl: max(1, (int) (is_numeric($ttl = config('entitlements.cache_ttl')) ? $ttl : 300)),
                prefix: is_string($prefix = config('entitlements.cache_prefix')) ? $prefix : 'core:entitlements:',
            );
        });

        $this->app->scoped(EntitlementService::class);
        $this->app->alias(EntitlementService::class, Entitlements::class);
        $this->app->scoped(QuotaGate::class, TenantQuotaGate::class);
    }

    private function registerPermissionServices(): void
    {
        $config = $this->app->make(ConfigRepository::class);

        /** @var array<string, mixed> $permission */
        $permission = require dirname(__DIR__, 2).'/config/permission.php';
        $existing = $config->get('permission', []);
        $config->set('permission', array_replace(is_array($existing) ? $existing : [], $permission));

        $this->registerDeployStep($config, 'deploy.expand_commands', SyncPermissions::NAME);
        $this->registerDeployStep($config, 'deploy.contract_commands', PrunePermissions::NAME);

        $this->app->singleton(PermissionCatalog::class);
        $this->app->scoped(TenantPermissionResolver::class);
        $this->app->alias(TenantPermissionResolver::class, TenantPermissions::class);
        $this->app->scoped(TwoFactorRequirement::class, TwoFactorRequirementResolver::class);
        $this->app->bindIf(PlatformAdministration::class, NoPlatformAdministration::class, true);
    }

    private function registerDeployStep(ConfigRepository $config, string $key, string $command): void
    {
        $commands = $config->get($key, []);
        $commands = is_array($commands) ? $commands : [];

        if (! in_array($command, $commands, true)) {
            $config->set($key, [...$commands, $command]);
        }
    }

    private function bootPermissions(): void
    {
        $this->app->make(PermissionCatalog::class)->all();

        Gate::before(static function (mixed $user, string $ability): ?bool {
            if (! $user instanceof Authenticatable) {
                return null;
            }

            $permissions = app(TenantPermissions::class);

            if (! $permissions->defined($ability)) {
                return null;
            }

            return $permissions->allows($user, $ability);
        });

        $this->app->make(HttpKernel::class)->appendMiddlewareToGroup('web', RequireTwoFactor::class);

        Event::listen(JobProcessing::class, function (): void {
            $this->app->make(PermissionRegistrar::class)->clearPermissionsCollection();
        });

        User::deleted(function (User $user): void {
            $this->app->make(DatabaseManager::class)->connection()->table('core_model_has_roles')
                ->where('model_type', $user->getMorphClass())
                ->where('model_id', $user->id)
                ->delete();
        });
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'core');
        $this->loadViewsFrom(dirname(__DIR__, 2).'/resources/views', 'core');

        Gate::policy(TenantInvitation::class, TenantInvitationPolicy::class);

        User::resolveRelationUsing('tenants', static fn (User $user): BelongsToMany => $user
            ->belongsToMany(Tenant::class, 'core_tenant_user', 'user_id', 'tenant_id')
            ->using(TenantUser::class)
            ->withPivot(['status', 'joined_at'])
            ->withTimestamps());

        Event::listen(FeatureFlagChanged::class, LogFeatureFlagChange::class);

        Event::listen([
            FeatureFlagChanged::class,
            TenantInvitationCreated::class,
            TenantInvitationAccepted::class,
            TenantInvitationResent::class,
            TenantInvitationRevoked::class,
            RoleAssigned::class,
            RoleRevoked::class,
            TenantSwitched::class,
            TenantCreated::class,
            PlanChanged::class,
            TenantModuleEntitlementChanged::class,
            TenantEntitlementOverridden::class,
            TenantProfileUpdated::class,
            TenantAccessModeChanged::class,
            TwoFactorReset::class,
        ], RecordAuditEvent::class);

        Event::listen([
            Login::class,
            Logout::class,
            Failed::class,
            TwoFactorAuthenticationFailed::class,
            TwoFactorAuthenticationEnabled::class,
            TwoFactorAuthenticationConfirmed::class,
            TwoFactorAuthenticationDisabled::class,
            RecoveryCodesGenerated::class,
            TwoFactorRecoveryCodeUsed::class,
            TwoFactorLockedOut::class,
        ], RecordAuthenticationEvent::class);

        Event::listen(TenantCreated::class, SendTenantWelcomeNotification::class);
        Event::listen(Verified::class, ClearRegistrationExpiry::class);

        $this->app->make(Router::class)->aliasMiddleware(EnsureFeatureIsActive::ALIAS, EnsureFeatureIsActive::class);
        $this->app->make(Router::class)->aliasMiddleware(EnsureEntitled::ALIAS, EnsureEntitled::class);

        $this->app->make(HttpKernel::class)->addToMiddlewarePriorityBefore(AuthenticatesRequests::class, EnsureFeatureIsActive::class);

        ScheduledEvent::macro('whenFeatureActive', function (string $flag): ScheduledEvent {
            return $this->when(static fn (): bool => app(FeatureFlags::class)->active($flag, FeatureContext::platform()));
        });

        $this->app->make(EmailVerificationDeadline::class)->register();
        $this->registerTenantSelection();
        $this->registerScheduleTenantMacro();
        $this->registerQueueTenantPropagation();
        $this->registerTenantLocaleCacheInvalidation();
        $this->registerEntitlementCacheInvalidation();
        $this->bootPermissions();

        if ($this->app->runningInConsole()) {
            $this->commands([
                SyncPermissions::class,
                PrunePermissions::class,
                ListFeatureFlags::class,
                EnableFeatureFlag::class,
                DisableFeatureFlag::class,
                PurgeFeatureFlags::class,
                SeedPlans::class,
                BackfillTenantPlans::class,
                SeedReferenceData::class,
                CheckTranslations::class,
                PruneAuditLogs::class,
                PruneConsentLogs::class,
                PruneNotifications::class,
                PruneInvitations::class,
                PruneUnverifiedRegistrations::class,
                PruneTenantExports::class,
                PurgeDeletedTenants::class,
                FinalizeDeletedTenants::class,
                AnonymizeExpiredRecords::class,
                RemindPrivacyDeadlines::class,
                ReportRetention::class,
            ]);
        }
    }

    private function registerTenantSelection(): void
    {
        $this->app->make(Router::class)->aliasMiddleware(EnsureTenantIsSelected::ALIAS, EnsureTenantIsSelected::class);

        $kernel = $this->app->make(HttpKernel::class);
        $kernel->addToMiddlewarePriorityAfter(StartSession::class, ResolveSelectedTenant::class);
        $kernel->appendMiddlewareToGroup('web', ResolveSelectedTenant::class);

        Inertia::share('tenancy', static fn (): array => app(TenantSelector::class)->sharedProps(request()));

        Event::listen(Login::class, static function (): void {
            app(TenantSelector::class)->forget(request());
        });
    }

    /**
     * Registers ScheduledEvent::forTenant() for in-process CallbackEvent tasks (Schedule::call / Schedule::job).
     */
    private function registerScheduleTenantMacro(): void
    {
        ScheduledEvent::macro('forTenant', function (int|string $tenantId): ScheduledEvent {
            if (! $this instanceof CallbackEvent) {
                throw new LogicException('ScheduledEvent::forTenant() only supports in-process Schedule::call() and Schedule::job() events.');
            }

            return $this
                ->before(static function () use ($tenantId): void {
                    app(CurrentTenantContext::class)->push($tenantId);
                })
                ->after(static function (): void {
                    app(CurrentTenantContext::class)->pop();
                });
        });
    }

    private function registerTenantLocaleCacheInvalidation(): void
    {
        $forget = function (Tenant $tenant): void {
            $this->app->make(CacheRepository::class)->forget(RequestLocaleResolver::tenantCacheKey((string) $tenant->getKey()));
        };

        Tenant::saved($forget);
        Tenant::deleted($forget);

        $forgetCountryTenants = function (Country $country): void {
            $cache = $this->app->make(CacheRepository::class);

            Tenant::query()->where('country_code', $country->code)->pluck('id')->each(
                static fn (int|string $tenantId): bool => $cache->forget(RequestLocaleResolver::tenantCacheKey((string) $tenantId)),
            );
        };

        Country::saved($forgetCountryTenants);
        Country::deleted($forgetCountryTenants);
    }

    private function registerEntitlementCacheInvalidation(): void
    {
        $forgetCatalog = function (): void {
            $this->app->make(EntitlementCache::class)->forgetCatalog();
        };

        Plan::saved($forgetCatalog);
        Plan::deleted($forgetCatalog);
        Addon::saved($forgetCatalog);
        Addon::deleted($forgetCatalog);

        $forgetTenant = function (int|string $tenantId): void {
            if ($this->app->resolved(EntitlementService::class)) {
                $this->app->make(EntitlementService::class)->forget($tenantId);

                return;
            }

            $this->app->make(EntitlementCache::class)->forgetTenant($tenantId);
        };

        TenantEntitlement::saved(static fn (TenantEntitlement $entitlement) => $forgetTenant($entitlement->tenant_id));
        TenantEntitlement::deleted(static fn (TenantEntitlement $entitlement) => $forgetTenant($entitlement->tenant_id));
        TenantModule::saved(static fn (TenantModule $module) => $forgetTenant($module->tenant_id));
        TenantModule::deleted(static fn (TenantModule $module) => $forgetTenant($module->tenant_id));
        Tenant::deleted(static fn (Tenant $tenant) => $forgetTenant($tenant->id));
    }

    private function registerQueueTenantPropagation(): void
    {
        TenantQueuePayloadHook::register();

        $this->app->make(TenantQueuePropagator::class)->registerListeners(
            $this->app->make(Dispatcher::class),
        );
    }
}
