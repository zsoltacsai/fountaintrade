<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Activation;

use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfileDirectory;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\InvoicingOwn\Models\OwnInvoicingSetting;
use Illuminate\Support\Facades\DB;

final readonly class OwnInvoicerActivation
{
    public const string FLAG = 'invoicing-own.provider';

    public function __construct(
        private TenantContext $tenants,
        private TenantInvoiceProfileDirectory $sellerProfiles,
        private InvoiceCountryProfileRegistry $profiles,
        private FeatureFlags $features,
        private AuditLog $audit,
    ) {}

    public function tenantId(): int
    {
        return (int) $this->tenants->currentTenantId();
    }

    public function flagActive(): bool
    {
        $tenantId = $this->tenants->currentTenantId();

        return $tenantId !== null && $this->features->active(self::FLAG, new FeatureContext($tenantId));
    }

    public function settings(): ?OwnInvoicingSetting
    {
        return OwnInvoicingSetting::query()->first();
    }

    public function isActive(): bool
    {
        return $this->settings()?->isActive() === true;
    }

    public function sellerProfile(): ?InvoiceCountryProfile
    {
        $country = $this->sellerProfiles->current()?->countryCode;

        return $country === null ? null : $this->profiles->find($country);
    }

    /**
     * @param  list<string>  $accepted
     *
     * @throws ActivationRefused
     */
    public function activate(int $actorId, array $accepted, ?string $ip, ?string $userAgent): OwnInvoicingSetting
    {
        $tenantId = (int) $this->tenants->currentTenantId();
        $required = $this->requiredDeclarations();
        $accepted = array_values(array_unique($accepted));

        if (array_diff($required, $accepted) !== [] || array_diff($accepted, $required) !== []) {
            throw ActivationRefused::because('declarations_incomplete');
        }

        $profile = $this->sellerProfile();

        if ($profile === null) {
            throw ActivationRefused::because('no_country_profile');
        }

        $version = (string) config('invoicing-own.declarations_version');

        $setting = DB::transaction(function () use ($tenantId, $actorId, $accepted, $profile, $version): OwnInvoicingSetting {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
            $setting = OwnInvoicingSetting::query()->first() ?? new OwnInvoicingSetting;
            $setting->fill([
                'profile_country_code' => $profile->countryCode(),
                'profile_version' => $profile->version(),
                'activated_at' => now(),
                'activated_by' => $actorId,
                'deactivated_at' => null,
                'deactivated_by' => null,
                'declarations_version' => $version,
                'declarations' => $accepted,
            ])->save();

            return $setting;
        });

        $this->audit->record(new AuditEntry(
            action: 'invoicing-own.activated',
            tenantId: $tenantId,
            actorId: $actorId,
            subjectType: 'invoicing_own_settings',
            subjectId: $setting->id,
            context: [
                'country' => $profile->countryCode(),
                'profile_version' => $profile->version(),
                'declarations_version' => $version,
                'declarations' => $accepted,
            ],
            ip: $ip,
            userAgent: $userAgent,
            occurredAt: now()->toImmutable(),
        ));

        return $setting;
    }

    public function deactivate(int $actorId, ?string $ip, ?string $userAgent): void
    {
        $tenantId = (int) $this->tenants->currentTenantId();

        $setting = DB::transaction(function () use ($tenantId, $actorId): ?OwnInvoicingSetting {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
            $setting = OwnInvoicingSetting::query()->first();

            if ($setting === null || ! $setting->isActive()) {
                return null;
            }

            $setting->fill(['deactivated_at' => now(), 'deactivated_by' => $actorId])->save();

            return $setting;
        });

        if ($setting === null) {
            return;
        }

        $this->audit->record(new AuditEntry(
            action: 'invoicing-own.deactivated',
            tenantId: $tenantId,
            actorId: $actorId,
            subjectType: 'invoicing_own_settings',
            subjectId: $setting->id,
            ip: $ip,
            userAgent: $userAgent,
            occurredAt: now()->toImmutable(),
        ));
    }

    /**
     * @return list<string>
     */
    public function requiredDeclarations(): array
    {
        /** @var list<string> $declarations */
        $declarations = array_values((array) config('invoicing-own.declarations', []));

        return $declarations;
    }
}
