<?php

declare(strict_types=1);

namespace FountainTrade\Core\Privacy;

use FountainTrade\Core\Contracts\Privacy\ConsentModel;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegime;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimeKey;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimes;
use FountainTrade\Core\Contracts\Privacy\TransferMechanism;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantProfile;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use InvalidArgumentException;

final readonly class ConfigPrivacyRegimes implements PrivacyRegimes
{
    public function __construct(
        private ConfigRepository $config,
        private TenantContext $tenants,
    ) {}

    public function forCountry(string $countryCode, ?string $usState = null): PrivacyRegime
    {
        $country = $this->normalizeCountry($countryCode);
        $key = $this->keyFor($country);
        $state = $key === PrivacyRegimeKey::Us ? $this->normalizeState($usState) : null;

        return $this->build($key, $country, $state);
    }

    public function forTenant(int $tenantId): PrivacyRegime
    {
        $tenant = Tenant::query()->withTrashed()->findOrFail($tenantId);

        $state = TenantProfile::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->value('headquarters_state');

        return $this->forCountry($tenant->country_code, is_string($state) ? $state : null);
    }

    public function forCurrentTenant(): PrivacyRegime
    {
        $tenantId = $this->tenants->currentTenantId();

        if ($tenantId === null || ! ctype_digit($tenantId)) {
            throw MissingTenantContext::forModel(Tenant::class);
        }

        return $this->forTenant((int) $tenantId);
    }

    /**
     * @return list<PrivacyRegimeKey>
     */
    public function keys(): array
    {
        return PrivacyRegimeKey::cases();
    }

    private function build(PrivacyRegimeKey $key, string $country, ?string $state): PrivacyRegime
    {
        $definition = $this->array('core_privacy_regimes.regimes.'.$key->value);
        $authority = $this->array('core_privacy_regimes.country_authorities.'.$country);
        $authority = $authority !== [] ? $authority : $this->array('core_privacy_regimes.regimes.'.$key->value.'.authority');

        $retention = $this->config->get('core_privacy_regimes.accounting_retention_years.'.$country);
        $verified = in_array($country, $this->strings('core_privacy_regimes.verified_retention_countries'), true);

        $stateLaw = $state === null
            ? null
            : $this->config->get('core_privacy_regimes.us_state_laws.'.$state);

        return new PrivacyRegime(
            key: $key,
            countryCode: $country,
            usState: $state,
            laws: $this->strings('core_privacy_regimes.regimes.'.$key->value.'.laws'),
            stateLaw: is_string($stateLaw) ? $stateLaw : null,
            authorityName: $this->text($authority['name'] ?? null),
            authorityUrl: $this->text($authority['url'] ?? null),
            requestDeadlineDays: $this->int($definition['request_deadline_days'] ?? null),
            requestExtensionDays: $this->int($definition['request_extension_days'] ?? null),
            breachNoticeHours: isset($definition['breach_notice_hours']) ? $this->int($definition['breach_notice_hours']) : null,
            consentModel: ConsentModel::from($this->text($definition['consent_model'] ?? null)),
            honorsGlobalPrivacyControl: (bool) ($definition['honors_gpc'] ?? true),
            requiresSaleOptOut: (bool) ($definition['requires_sale_opt_out'] ?? false),
            transferMechanism: TransferMechanism::from($this->text($definition['transfer_mechanism'] ?? null)),
            accountingRetentionYears: is_int($retention) ? $retention : $this->int($definition['accounting_retention_years'] ?? null),
            accountingRetentionVerified: $verified && is_int($retention),
            dpaAnnex: $this->text($definition['dpa_annex'] ?? null),
            stateLawVerified: $state === null || ! in_array($state, $this->strings('core_privacy_regimes.unverified_us_state_laws'), true),
        );
    }

    private function keyFor(string $country): PrivacyRegimeKey
    {
        return match (true) {
            $country === 'GB' => PrivacyRegimeKey::Uk,
            $country === 'US' => PrivacyRegimeKey::Us,
            in_array($country, $this->strings('core_privacy_regimes.eu_countries'), true) => PrivacyRegimeKey::Eu,
            default => PrivacyRegimeKey::Other,
        };
    }

    private function normalizeCountry(string $countryCode): string
    {
        $code = strtoupper(trim($countryCode));

        if ($code === 'UK') {
            return 'GB';
        }

        if (preg_match('/^[A-Z]{2}$/', $code) !== 1) {
            throw new InvalidArgumentException('The country code must be an ISO 3166-1 alpha-2 code.');
        }

        return $code;
    }

    private function normalizeState(?string $state): ?string
    {
        if ($state === null) {
            return null;
        }

        $code = strtoupper(trim($state));

        return preg_match('/^[A-Z]{2}$/', $code) === 1 ? $code : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function array(string $key): array
    {
        $value = $this->config->get($key);

        return is_array($value) ? $value : [];
    }

    /**
     * @return list<string>
     */
    private function strings(string $key): array
    {
        return array_values(array_filter($this->array($key), is_string(...)));
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
