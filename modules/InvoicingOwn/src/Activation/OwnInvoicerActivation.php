<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Activation;

use App\Models\User;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfileDirectory;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\InvoicingOwn\Models\OwnInvoicingSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

final readonly class OwnInvoicerActivation
{
    public const string FLAG = 'invoicing-own.provider';

    public const string PERMISSION = 'invoicing.own.manage';

    public const string PROFILE_DISABLED = 'profile_flag_disabled';

    public function __construct(
        private TenantContext $tenants,
        private TenantInvoiceProfileDirectory $sellerProfiles,
        private InvoiceCountryProfileRegistry $profiles,
        private FeatureFlags $features,
        private AuditLog $audit,
        private TenantPermissions $permissions,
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

    public function declarationsApproved(?string $version = null): bool
    {
        $version ??= (string) config('invoicing-own.declarations_version');

        if (config('app.env') !== 'production') {
            return true;
        }

        return ! str_ends_with($version, '-draft')
            && in_array($version, (array) config('invoicing-own.approved_declarations_versions', []), true);
    }

    /**
     * @param  list<string>  $accepted
     *
     * @throws ActivationRefused
     */
    public function activate(User $actor, #[SensitiveParameter] string $password, array $accepted, ?string $ip, ?string $userAgent): OwnInvoicingSetting
    {
        $this->assertMayManage($actor, $password);

        $tenantId = $this->tenantId();
        $required = $this->requiredDeclarations();
        $accepted = array_values(array_unique($accepted));

        if (array_diff($required, $accepted) !== [] || array_diff($accepted, $required) !== []) {
            throw ActivationRefused::because('declarations_incomplete');
        }

        if (! $this->declarationsApproved()) {
            throw ActivationRefused::because('declarations_not_approved');
        }

        $profile = $this->sellerProfile();

        if ($profile === null) {
            throw ActivationRefused::because('no_country_profile');
        }

        foreach ($profile->readiness($tenantId) as $issue) {
            if ($issue->code === self::PROFILE_DISABLED) {
                throw ActivationRefused::because('profile_not_enabled');
            }
        }

        $version = (string) config('invoicing-own.declarations_version');
        $now = now();
        $program = ProgramIdentity::current();
        $taxNumber = $this->sellerProfiles->current()?->taxNumber;

        $setting = DB::transaction(function () use ($tenantId, $actor, $accepted, $profile, $version, $now, $program, $taxNumber): OwnInvoicingSetting {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
            $setting = OwnInvoicingSetting::query()->first() ?? new OwnInvoicingSetting;
            $setting->fill([
                'profile_country_code' => $profile->countryCode(),
                'profile_version' => $profile->version(),
                'activated_at' => $now,
                'activated_by' => $actor->id,
                'deactivated_at' => null,
                'deactivated_by' => null,
                'declarations_version' => $version,
                'declarations' => $accepted,
            ])->save();

            DB::table('invoicing_own_activation_evidence')->insert([
                'tenant_id' => $tenantId,
                'event' => 'activated',
                'actor_user_id' => $actor->id,
                'country_code' => $profile->countryCode(),
                'profile_version' => $profile->version(),
                'declarations_version' => $version,
                'declarations' => json_encode($accepted, JSON_THROW_ON_ERROR),
                'program_name' => $program->name,
                'program_identifier' => $program->identifier,
                'program_version' => $program->version,
                'tenant_tax_number' => $taxNumber,
                'occurred_at' => $now,
                'created_at' => $now,
            ]);

            return $setting;
        });

        $this->audit->record(new AuditEntry(
            action: 'invoicing-own.activated',
            tenantId: $tenantId,
            actorId: $actor->id,
            subjectType: 'invoicing_own_settings',
            subjectId: $setting->id,
            context: [
                'country' => $profile->countryCode(),
                'profile_version' => $profile->version(),
                'declarations_version' => $version,
                'declarations' => $accepted,
                'program_identifier' => $program->identifier,
                'program_version' => $program->version,
            ],
            ip: $ip,
            userAgent: $userAgent,
            occurredAt: now()->toImmutable(),
        ));

        return $setting;
    }

    /**
     * @throws ActivationRefused
     */
    public function deactivate(User $actor, #[SensitiveParameter] string $password, ?string $ip, ?string $userAgent): void
    {
        $this->assertMayManage($actor, $password);

        $tenantId = $this->tenantId();
        $now = now();

        $setting = DB::transaction(function () use ($tenantId, $actor, $now): ?OwnInvoicingSetting {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
            $setting = OwnInvoicingSetting::query()->first();

            if ($setting === null || ! $setting->isActive()) {
                return null;
            }

            $setting->fill(['deactivated_at' => $now, 'deactivated_by' => $actor->id])->save();

            DB::table('invoicing_own_activation_evidence')->insert([
                'tenant_id' => $tenantId,
                'event' => 'deactivated',
                'actor_user_id' => $actor->id,
                'country_code' => $setting->profile_country_code,
                'profile_version' => $setting->profile_version,
                'declarations_version' => $setting->declarations_version,
                'declarations' => null,
                'occurred_at' => $now,
                'created_at' => $now,
            ]);

            return $setting;
        });

        if ($setting === null) {
            return;
        }

        $this->audit->record(new AuditEntry(
            action: 'invoicing-own.deactivated',
            tenantId: $tenantId,
            actorId: $actor->id,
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
        $country = $this->sellerProfiles->current()?->countryCode;
        $default = (array) config('invoicing-own.declarations', []);

        /** @var list<string> $declarations */
        $declarations = array_values($country === null ? $default : (array) config('invoicing-own.declarations_by_country.'.$country, $default));

        return $declarations;
    }

    /**
     * @throws ActivationRefused
     */
    private function assertMayManage(User $actor, #[SensitiveParameter] string $password): void
    {
        if ($this->tenants->currentTenantId() === null || ! $this->permissions->allows($actor, self::PERMISSION)) {
            throw ActivationRefused::because('not_authorized');
        }

        if ($password === '' || ! Hash::check($password, (string) $actor->getAuthPassword())) {
            throw ActivationRefused::because('password_invalid');
        }
    }
}
