<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\ExchangeRates;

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
use FountainTrade\InvoicingHu\Models\ExchangeRateSetting;

final readonly class ExchangeRateSettings
{
    public const string FLAG = 'invoicing-hu.foreign-currency';

    public const string PERMISSION = 'invoicing.own.manage';

    public const string MODULE = 'invoicing-hu';

    public const string COUNTRY = 'HU';

    public function __construct(
        private TenantContext $tenants,
        private TenantInvoiceProfileDirectory $sellers,
        private FeatureFlags $features,
        private TenantPermissions $permissions,
        private Entitlements $entitlements,
        private AuditLog $audit,
    ) {}

    /**
     * @throws ExchangeRateRefused
     */
    public function current(User $actor): ?ExchangeRateSetting
    {
        $this->assertAvailable($actor);

        return ExchangeRateSetting::query()->first();
    }

    /**
     * @throws ExchangeRateRefused
     */
    public function declare(User $actor, ExchangeRateBasis $basis, ?CarbonImmutable $notifiedOn, ?string $ip, ?string $userAgent): ExchangeRateSetting
    {
        $tenantId = $this->assertAvailable($actor);
        $today = CarbonImmutable::now('Europe/Budapest')->startOfDay();

        if ($basis->isOfficial() && ($notifiedOn === null || $notifiedOn->startOfDay()->greaterThan($today))) {
            throw ExchangeRateRefused::because(ExchangeRateRefused::NOTIFICATION_REQUIRED);
        }

        $existing = ExchangeRateSetting::query()->first();

        if ($existing !== null && $existing->basis !== $basis && self::lockedUntil($existing)?->greaterThanOrEqualTo($today) === true) {
            throw ExchangeRateRefused::because(ExchangeRateRefused::BASIS_LOCKED);
        }

        $setting = $existing ?? new ExchangeRateSetting;
        $setting->fill([
            'basis' => $basis,
            'notified_on' => $basis->isOfficial() ? $notifiedOn : null,
            'declared_by' => $actor->id,
            'declared_at' => $existing !== null && $existing->basis === $basis ? $existing->declared_at : now()->toImmutable(),
        ]);
        $setting->save();

        $this->record('invoicing_hu.exchange_rate.declared', $tenantId, $actor, [
            'basis' => $basis->value,
            'notified_on' => $setting->notified_on?->toDateString(),
        ], $ip, $userAgent);

        return $setting;
    }

    /**
     * @throws ExchangeRateRefused
     */
    public function revoke(User $actor, ?string $ip, ?string $userAgent): void
    {
        $tenantId = $this->assertAvailable($actor);
        $existing = ExchangeRateSetting::query()->first();

        if ($existing === null) {
            throw ExchangeRateRefused::because(ExchangeRateRefused::NOT_DECLARED);
        }

        if (self::lockedUntil($existing)?->greaterThanOrEqualTo(CarbonImmutable::now('Europe/Budapest')->startOfDay()) === true) {
            throw ExchangeRateRefused::because(ExchangeRateRefused::BASIS_LOCKED);
        }

        $basis = $existing->basis->value;
        $existing->delete();

        $this->record('invoicing_hu.exchange_rate.revoked', $tenantId, $actor, ['basis' => $basis], $ip, $userAgent);
    }

    public static function lockedUntil(ExchangeRateSetting $setting): ?CarbonImmutable
    {
        if (! $setting->basis->isOfficial()) {
            return null;
        }

        return CarbonImmutable::create($setting->declared_at->year + 1, 12, 31, 0, 0, 0, 'Europe/Budapest');
    }

    /**
     * @throws ExchangeRateRefused
     */
    private function assertAvailable(User $actor): int
    {
        $tenantId = $this->tenants->currentTenantId();
        $profile = $this->sellers->current();

        if (
            $tenantId === null
            || $profile === null
            || $profile->countryCode !== self::COUNTRY
            || ! $this->features->active(self::FLAG, new FeatureContext((int) $tenantId))
            || ! $this->entitlements->hasPlan()
            || ! $this->entitlements->hasModule(self::MODULE)
            || ! $this->permissions->allows($actor, self::PERMISSION)
        ) {
            throw ExchangeRateRefused::because(ExchangeRateRefused::UNAVAILABLE);
        }

        return (int) $tenantId;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function record(string $action, int $tenantId, User $actor, array $context, ?string $ip, ?string $userAgent): void
    {
        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $tenantId,
            actorId: $actor->id,
            subjectType: 'invoicing_hu_exchange_rate',
            subjectId: $tenantId,
            context: $context,
            ip: $ip,
            userAgent: $userAgent,
            occurredAt: now()->toImmutable(),
        ));
    }
}
