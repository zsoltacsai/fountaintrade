<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Keys;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfileDirectory;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\InvoicingHu\Models\NavPendingCredential;
use FountainTrade\InvoicingHu\Nav\NavCallOutcome;
use FountainTrade\InvoicingHu\Nav\NavClient;
use FountainTrade\InvoicingHu\Nav\NavEndpointRefused;
use FountainTrade\InvoicingHu\Nav\NavSoftware;
use FountainTrade\InvoicingHu\Nav\NavSoftwareInvalid;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

final readonly class NavKeyManager
{
    public const string FLAG = 'invoicing-hu.nav-reporting';

    public const string PERMISSION = 'invoicing.nav-credentials.manage';

    public const string MODULE = 'invoicing-hu';

    public const string COUNTRY = 'HU';

    public const string SUPERSEDED = 'SUPERSEDED';

    private const int PENDING_TTL_HOURS = 24;

    public function __construct(
        private TenantContext $tenants,
        private TenantInvoiceProfileDirectory $sellers,
        private FeatureFlags $features,
        private TenantPermissions $permissions,
        private Entitlements $entitlements,
        private NavTechnicalUserSettingsDirectory $directory,
        private NavClient $client,
        private NavSoftware $software,
        private NavProductionApprovals $approvals,
        private AuditLog $audit,
    ) {}

    /**
     * @return array<string, NavKeyStatus>
     *
     * @throws NavKeyRefused
     */
    public function status(User $actor): array
    {
        $tenantId = $this->assertMayManage($actor);

        $statuses = [];

        foreach (NavEnvironment::cases() as $environment) {
            $rotation = $this->directory->rotation($environment);
            $pending = $this->pending($environment);

            $configured = $this->directory->credentials($environment)?->configured() === true;

            $statuses[$environment->value] = new NavKeyStatus(
                available: $this->environmentAvailable($environment, $tenantId),
                configured: $configured,
                changedAt: $rotation?->changedAt,
                verifiedAt: $configured ? $rotation?->verifiedAt : null,
                pending: $pending !== null,
                lastAttemptCode: $pending?->last_attempt_code,
                lastAttemptAt: $pending?->last_attempt_at,
            );
        }

        return $statuses;
    }

    /**
     * @param  array<string, string>  $values
     *
     * @throws NavKeyRefused
     */
    public function submit(
        User $actor,
        NavEnvironment $environment,
        #[SensitiveParameter] array $values,
        #[SensitiveParameter] string $password,
        ?string $ip,
        ?string $userAgent,
    ): NavKeyAttempt {
        $tenantId = $this->assertMayChange($actor, $environment, $password);
        $this->assertSoftwareReady($environment);
        $values = $this->completeValues($values);
        $this->assertSellerTaxNumber($values['tax_number']);

        $revision = DB::transaction(function () use ($tenantId, $environment, $values, $actor): int {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
            $pending = NavPendingCredential::query()->where('environment', $environment->value)->first() ?? new NavPendingCredential;
            $revision = $pending->exists ? $pending->revision + 1 : 1;
            $pending->fill([
                'environment' => $environment->value,
                'credentials' => $values,
                'revision' => $revision,
                'saved_by' => $actor->id,
                'last_attempt_at' => null,
                'last_attempt_code' => null,
            ])->save();

            return $revision;
        });

        return $this->verify($actor, $tenantId, $environment, $revision, $ip, $userAgent);
    }

    /**
     * @throws NavKeyRefused
     */
    public function verifyPending(User $actor, NavEnvironment $environment, #[SensitiveParameter] string $password, ?string $ip, ?string $userAgent): NavKeyAttempt
    {
        $tenantId = $this->assertMayChange($actor, $environment, $password);
        $this->assertSoftwareReady($environment);
        $pending = $this->pending($environment);

        if ($pending === null) {
            throw NavKeyRefused::because(NavKeyRefused::NOTHING_PENDING);
        }

        return $this->verify($actor, $tenantId, $environment, $pending->revision, $ip, $userAgent);
    }

    /**
     * @throws NavKeyRefused
     */
    public function discardPending(User $actor, NavEnvironment $environment, #[SensitiveParameter] string $password, ?string $ip, ?string $userAgent): void
    {
        $tenantId = $this->assertMayChange($actor, $environment, $password);
        $deleted = NavPendingCredential::query()->where('environment', $environment->value)->delete();

        if ($deleted > 0) {
            $this->record('invoicing-hu.nav-keys.discarded', $tenantId, $actor, $environment, [], $ip, $userAgent);
        }
    }

    /**
     * @throws NavKeyRefused
     */
    public function revoke(User $actor, NavEnvironment $environment, #[SensitiveParameter] string $password, ?string $ip, ?string $userAgent): bool
    {
        $tenantId = $this->assertMayChange($actor, $environment, $password);
        $blank = array_fill_keys(NavTechnicalUserCredentials::FIELDS, '');

        $revoked = DB::transaction(function () use ($tenantId, $environment, $blank): bool {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
            NavPendingCredential::query()->where('environment', $environment->value)->delete();

            if ($this->directory->credentials($environment)?->configured() !== true) {
                return false;
            }

            $this->directory->save($blank, $environment);

            return true;
        });

        if ($revoked) {
            $this->record('invoicing-hu.nav-keys.revoked', $tenantId, $actor, $environment, [], $ip, $userAgent);
        }

        return $revoked;
    }

    private function verify(User $actor, int $tenantId, NavEnvironment $environment, int $revision, ?string $ip, ?string $userAgent): NavKeyAttempt
    {
        $pending = NavPendingCredential::query()->where('environment', $environment->value)->first();

        if ($pending === null || $pending->revision !== $revision) {
            return new NavKeyAttempt(false, null, self::SUPERSEDED);
        }

        $values = $pending->credentials;

        try {
            $result = $this->client->tokenExchange($environment, new NavTechnicalUserCredentials($values))->call;
        } catch (NavEndpointRefused) {
            throw NavKeyRefused::because(NavKeyRefused::UNAVAILABLE);
        } catch (NavSoftwareInvalid) {
            throw NavKeyRefused::because(NavKeyRefused::SOFTWARE_NOT_READY);
        }

        if (! $result->succeeded()) {
            $this->markAttempt($environment, $revision, (string) $result->errorCode);
            $this->record('invoicing-hu.nav-keys.verification_failed', $tenantId, $actor, $environment, [
                'outcome' => $result->outcome->value,
                'code' => $result->errorCode,
            ], $ip, $userAgent);

            return new NavKeyAttempt(false, $result->outcome, $result->errorCode);
        }

        $activated = DB::transaction(function () use ($tenantId, $environment, $revision, $values): bool {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
            $current = NavPendingCredential::query()->where('environment', $environment->value)->first();

            if ($current === null || $current->revision !== $revision) {
                return false;
            }

            $this->directory->save($values, $environment);
            $this->directory->markVerified($environment);
            $current->delete();

            return true;
        });

        if (! $activated) {
            return new NavKeyAttempt(false, null, self::SUPERSEDED);
        }

        $this->record('invoicing-hu.nav-keys.activated', $tenantId, $actor, $environment, [], $ip, $userAgent);

        return new NavKeyAttempt(true, NavCallOutcome::Ok, null);
    }

    private function markAttempt(NavEnvironment $environment, int $revision, string $code): void
    {
        NavPendingCredential::query()
            ->where('environment', $environment->value)
            ->where('revision', $revision)
            ->toBase()
            ->update(['last_attempt_at' => now(), 'last_attempt_code' => substr($code, 0, 64)]);
    }

    private function pending(NavEnvironment $environment): ?NavPendingCredential
    {
        $pending = NavPendingCredential::query()->where('environment', $environment->value)->first();

        if ($pending !== null && $pending->updated_at->lt(CarbonImmutable::now()->subHours(self::PENDING_TTL_HOURS))) {
            $pending->delete();

            return null;
        }

        return $pending;
    }

    /**
     * @throws NavKeyRefused
     */
    private function assertMayManage(User $actor): int
    {
        $tenantId = $this->tenants->currentTenantId();
        $profile = $tenantId === null ? null : $this->sellers->current();

        if (
            $tenantId === null
            || $profile === null
            || $profile->countryCode !== self::COUNTRY
            || ! $this->features->active(self::FLAG, new FeatureContext($tenantId))
            || ! $this->entitlements->hasPlan()
            || ! $this->entitlements->hasModule(self::MODULE)
            || ! $this->permissions->allows($actor, self::PERMISSION)
        ) {
            throw NavKeyRefused::because(NavKeyRefused::UNAVAILABLE);
        }

        return (int) $tenantId;
    }

    /**
     * @throws NavKeyRefused
     */
    private function assertMayChange(User $actor, NavEnvironment $environment, #[SensitiveParameter] string $password): int
    {
        $tenantId = $this->assertMayManage($actor);

        if (! $this->environmentAvailable($environment, $tenantId)) {
            throw NavKeyRefused::because(NavKeyRefused::UNAVAILABLE);
        }

        if (! $actor->hasEnabledTwoFactorAuthentication()) {
            throw NavKeyRefused::because(NavKeyRefused::TWO_FACTOR_REQUIRED);
        }

        if ($password === '' || ! Hash::check($password, (string) $actor->getAuthPassword())) {
            throw NavKeyRefused::because(NavKeyRefused::PASSWORD_INVALID);
        }

        return $tenantId;
    }

    /**
     * @throws NavKeyRefused
     */
    private function assertSoftwareReady(NavEnvironment $environment): void
    {
        try {
            $this->software->assertUsable($environment);
        } catch (NavSoftwareInvalid) {
            throw NavKeyRefused::because(NavKeyRefused::SOFTWARE_NOT_READY);
        }
    }

    private function environmentAvailable(NavEnvironment $environment, int $tenantId): bool
    {
        return $environment === NavEnvironment::Test
            || (config('invoicing-hu.nav.production_enabled') === true && $this->approvals->isApproved($tenantId));
    }

    /**
     * @param  array<string, string>  $values
     * @return array<string, string>
     *
     * @throws NavKeyRefused
     */
    private function completeValues(#[SensitiveParameter] array $values): array
    {
        $complete = [];

        foreach (NavTechnicalUserCredentials::FIELDS as $field) {
            $value = $values[$field] ?? '';

            if (trim($value) === '') {
                throw NavKeyRefused::because(NavKeyRefused::CREDENTIALS_INCOMPLETE);
            }

            $complete[$field] = in_array($field, ['login', 'tax_number'], true) ? trim($value) : $value;
        }

        if (preg_match('/^[0-9]{8}$/D', $complete['tax_number']) !== 1 || strlen($complete['exchange_key']) !== 16) {
            throw NavKeyRefused::because(NavKeyRefused::CREDENTIALS_INCOMPLETE);
        }

        return $complete;
    }

    /**
     * @throws NavKeyRefused
     */
    private function assertSellerTaxNumber(string $taxNumber): void
    {
        $seller = preg_replace('/\D/', '', (string) $this->sellers->current()?->taxNumber);

        if (! is_string($seller) || substr($seller, 0, 8) !== $taxNumber) {
            throw NavKeyRefused::because(NavKeyRefused::TAX_NUMBER_MISMATCH);
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function record(string $action, int $tenantId, User $actor, NavEnvironment $environment, array $context, ?string $ip, ?string $userAgent): void
    {
        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $tenantId,
            actorId: $actor->id,
            subjectType: 'invoicing_hu_nav_keys',
            subjectId: $environment->value,
            context: ['environment' => $environment->value, ...$context],
            ip: $ip,
            userAgent: $userAgent,
            occurredAt: now()->toImmutable(),
        ));
    }
}
