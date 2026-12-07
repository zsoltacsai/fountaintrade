<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Privacy;

use FountainTrade\Core\Contracts\Privacy\ConsentModel;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimeKey;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimes;
use FountainTrade\Core\Contracts\Privacy\TransferMechanism;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PrivacyRegimesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, PrivacyRegimeKey}>
     */
    public static function countries(): array
    {
        return [
            'hungary' => ['HU', PrivacyRegimeKey::Eu],
            'germany' => ['de', PrivacyRegimeKey::Eu],
            'norway in the EEA' => ['NO', PrivacyRegimeKey::Eu],
            'united kingdom' => ['GB', PrivacyRegimeKey::Uk],
            'united kingdom alias' => ['uk', PrivacyRegimeKey::Uk],
            'united states' => ['US', PrivacyRegimeKey::Us],
            'other country' => ['JP', PrivacyRegimeKey::Other],
        ];
    }

    #[DataProvider('countries')]
    public function test_the_regime_follows_the_country(string $country, PrivacyRegimeKey $expected): void
    {
        $this->assertSame($expected, $this->regimes()->forCountry($country)->key);
    }

    public function test_every_eu_member_state_maps_to_the_eu_regime(): void
    {
        foreach ((array) config('core_privacy_regimes.eu_countries') as $country) {
            $this->assertSame(PrivacyRegimeKey::Eu, $this->regimes()->forCountry((string) $country)->key, (string) $country);
        }
    }

    public function test_the_hungarian_profile_names_the_authority_and_the_verified_retention(): void
    {
        $regime = $this->regimes()->forCountry('HU');

        $this->assertSame(30, $regime->requestDeadlineDays);
        $this->assertSame(72, $regime->breachNoticeHours);
        $this->assertSame(ConsentModel::OptIn, $regime->consentModel);
        $this->assertSame(TransferMechanism::StandardContractualClauses, $regime->transferMechanism);
        $this->assertStringContainsString('NAIH', $regime->authorityName);
        $this->assertSame('https://naih.hu', $regime->authorityUrl);
        $this->assertSame(8, $regime->accountingRetentionYears);
        $this->assertTrue($regime->accountingRetentionVerified);
        $this->assertSame('eu', $regime->dpaAnnex);
    }

    public function test_another_eu_country_uses_the_generic_authority_and_an_unverified_retention(): void
    {
        $regime = $this->regimes()->forCountry('DE');

        $this->assertStringContainsString('European Data Protection Board', $regime->authorityName);
        $this->assertFalse($regime->accountingRetentionVerified);
    }

    public function test_the_united_kingdom_profile(): void
    {
        $regime = $this->regimes()->forCountry('GB');

        $this->assertSame(TransferMechanism::UkAddendum, $regime->transferMechanism);
        $this->assertStringContainsString('ICO', $regime->authorityName);
        $this->assertSame('uk', $regime->dpaAnnex);
        $this->assertFalse($regime->accountingRetentionVerified);
    }

    public function test_the_united_states_profile_is_opt_out_with_a_state_law(): void
    {
        $regime = $this->regimes()->forCountry('US', 'ca');

        $this->assertSame(ConsentModel::OptOut, $regime->consentModel);
        $this->assertSame(45, $regime->requestDeadlineDays);
        $this->assertNull($regime->breachNoticeHours);
        $this->assertTrue($regime->requiresSaleOptOut);
        $this->assertTrue($regime->honorsGlobalPrivacyControl);
        $this->assertSame('CA', $regime->usState);
        $this->assertSame('CCPA/CPRA', $regime->stateLaw);
        $this->assertSame('us', $regime->dpaAnnex);
    }

    public function test_a_non_eu_country_without_a_profile_does_not_point_to_the_european_authority_list(): void
    {
        $regime = $this->regimes()->forCountry('BR');

        $this->assertSame(PrivacyRegimeKey::Other, $regime->key);
        $this->assertStringNotContainsString('edpb.europa.eu', $regime->authorityUrl);
    }

    public function test_the_newer_us_state_laws_are_present_and_marked_as_drafts(): void
    {
        $verified = $this->regimes()->forCountry('US', 'CA');
        $draft = $this->regimes()->forCountry('US', 'NJ');

        $this->assertTrue($verified->stateLawVerified);
        $this->assertSame('NJDPA', $draft->stateLaw);
        $this->assertFalse($draft->stateLawVerified);
    }

    public function test_an_unknown_or_malformed_us_state_has_no_state_law(): void
    {
        $this->assertNull($this->regimes()->forCountry('US', 'ZZ')->stateLaw);
        $this->assertNull($this->regimes()->forCountry('US', 'California')->usState);
        $this->assertNull($this->regimes()->forCountry('HU', 'CA')->usState);
    }

    public function test_a_malformed_country_code_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->regimes()->forCountry('HUN');
    }

    public function test_the_tenant_regime_comes_from_its_country_and_profile_state(): void
    {
        $tenant = Tenant::create(['name' => 'Texas Store', 'country_code' => 'US']);
        $this->profile($tenant, 'TX');

        $regime = $this->regimes()->forTenant($tenant->id);

        $this->assertSame(PrivacyRegimeKey::Us, $regime->key);
        $this->assertSame('TDPSA', $regime->stateLaw);
    }

    public function test_the_current_tenant_regime_uses_the_tenant_context(): void
    {
        $hungarian = Tenant::create(['name' => 'Budapest Store', 'country_code' => 'HU']);
        $british = Tenant::create(['name' => 'London Store', 'country_code' => 'GB']);

        $context = $this->app->make(ManagesTenantContext::class);

        $this->assertSame(PrivacyRegimeKey::Uk, $context->runAs($british->id, fn () => $this->regimes()->forCurrentTenant()->key));
        $this->assertSame(PrivacyRegimeKey::Eu, $context->runAs($hungarian->id, fn () => $this->regimes()->forCurrentTenant()->key));
    }

    public function test_the_current_tenant_regime_requires_a_tenant_context(): void
    {
        $this->expectException(MissingTenantContext::class);

        $this->regimes()->forCurrentTenant();
    }

    public function test_every_regime_key_has_a_complete_definition(): void
    {
        $regimes = $this->regimes();

        foreach ($regimes->keys() as $key) {
            $country = match ($key) {
                PrivacyRegimeKey::Eu => 'FR',
                PrivacyRegimeKey::Uk => 'GB',
                PrivacyRegimeKey::Us => 'US',
                PrivacyRegimeKey::Other => 'JP',
            };

            $regime = $regimes->forCountry($country);

            $this->assertSame($key, $regime->key);
            $this->assertGreaterThan(0, $regime->requestDeadlineDays);
            $this->assertNotSame('', $regime->authorityName);
            $this->assertNotSame([], $regime->laws);
        }
    }

    private function regimes(): PrivacyRegimes
    {
        return $this->app->make(PrivacyRegimes::class);
    }

    private function profile(Tenant $tenant, string $state): void
    {
        DB::table('core_tenant_profiles')->insert([
            'tenant_id' => $tenant->id,
            'company_type' => 'kft',
            'legal_name' => 'Test LLC',
            'vat_status' => 'vat_registered',
            'headquarters_country' => 'US',
            'headquarters_state' => $state,
            'headquarters_postal_code' => '73301',
            'headquarters_city' => 'Austin',
            'headquarters_street_name' => 'Main',
            'contact_name' => 'Owner',
            'contact_email' => 'contact@example.test',
            'invoice_notification_email' => 'invoices@example.test',
            'timezone' => 'America/Chicago',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
