<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Legal;

use FountainTrade\Core\Contracts\Legal\TenantPrivacyTemplates;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequests;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequestType;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class TenantPrivacyTemplatesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function combinations(): array
    {
        $cases = [];

        foreach (TenantPrivacyTemplates::KEYS as $key) {
            foreach (['hu', 'en'] as $locale) {
                $cases[$key.' '.$locale] = [$key, $locale];
            }
        }

        return $cases;
    }

    #[DataProvider('combinations')]
    public function test_every_template_renders_without_unfilled_variables_in_both_languages(string $key, string $locale): void
    {
        $tenant = $this->tenant('HU', 'Budapest Kft.');

        $document = $this->templates()->forTenant($tenant->id, $key, $locale);

        $this->assertNotNull($document);
        $this->assertTrue($document->translated);
        $this->assertFalse($document->reviewed);
        $this->assertStringNotContainsString('{{', $document->markdown);
        $this->assertNotEmpty($document->sections);
        $this->assertSame(hash('sha256', $document->markdown), $document->hash);
    }

    public function test_the_template_is_filled_with_the_company_details_of_the_tenant(): void
    {
        $tenant = $this->tenant('HU', 'Budapest Kft.');

        $document = $this->templates()->forTenant($tenant->id, TenantPrivacyTemplates::CUSTOMER_PRIVACY_NOTICE, 'hu');

        $this->assertNotNull($document);
        $this->assertStringContainsString('**Budapest Kft.**', $document->markdown);
        $this->assertStringContainsString('1051, Budapest, Fő utca 1, HU', $document->markdown);
        $this->assertStringContainsString('12345678-2-42', $document->markdown);
        $this->assertStringContainsString('contact@example.test', $document->markdown);
        $this->assertStringContainsString('8 év', $document->markdown);
    }

    public function test_a_tenant_without_a_profile_keeps_readable_placeholders(): void
    {
        $tenant = Tenant::create(['name' => 'Bare', 'country_code' => 'HU']);

        $document = $this->templates()->forTenant($tenant->id, TenantPrivacyTemplates::PROCESSING_RECORD, 'en');

        $this->assertNotNull($document);
        $this->assertStringContainsString('[Controller (your company) legal name]', $document->markdown);
        $this->assertStringNotContainsString('{{', $document->markdown);
    }

    public function test_the_regime_of_the_tenant_drives_the_rights_and_the_deadlines(): void
    {
        $hungarian = $this->templates()->forTenant($this->tenant('HU', 'A Kft.')->id, TenantPrivacyTemplates::CUSTOMER_PRIVACY_NOTICE, 'en');
        $british = $this->templates()->forTenant($this->tenant('GB', 'B Ltd')->id, TenantPrivacyTemplates::CUSTOMER_PRIVACY_NOTICE, 'en');
        $american = $this->templates()->forTenant($this->tenant('US', 'C Inc', 'CA')->id, TenantPrivacyTemplates::CUSTOMER_PRIVACY_NOTICE, 'en');

        $this->assertNotNull($hungarian);
        $this->assertNotNull($british);
        $this->assertNotNull($american);
        $this->assertStringContainsString('Articles 15–22', $hungarian->markdown);
        $this->assertStringContainsString('standard contractual clauses', $hungarian->markdown);
        $this->assertStringContainsString('UK GDPR', $british->markdown);
        $this->assertStringContainsString('UK International Data Transfer Addendum', $british->markdown);
        $this->assertStringContainsString('opt out of the sale or sharing', $american->markdown);
        $this->assertStringContainsString('within 45 days', $american->markdown);
        $this->assertStringNotContainsString('Articles 15–22', $american->markdown);
    }

    public function test_the_processing_record_uses_the_configured_retention_values(): void
    {
        config(['core_audit.retention_days' => 400, 'core_retention.tenant_delete_grace_days' => 21]);
        $tenant = $this->tenant('HU', 'Budapest Kft.');

        $document = $this->templates()->forTenant($tenant->id, TenantPrivacyTemplates::PROCESSING_RECORD, 'hu');

        $this->assertNotNull($document);
        $this->assertStringContainsString('400 napig', $document->markdown);
        $this->assertStringContainsString('21 napos haladék', $document->markdown);
        $this->assertStringContainsString('GDPR 30. cikk', $document->markdown);
    }

    public function test_an_unverified_accounting_period_is_flagged_in_the_template(): void
    {
        $verified = $this->templates()->forTenant($this->tenant('HU', 'A Kft.')->id, TenantPrivacyTemplates::PROCESSING_RECORD, 'en');
        $unverified = $this->templates()->forTenant($this->tenant('DE', 'B GmbH')->id, TenantPrivacyTemplates::PROCESSING_RECORD, 'en');

        $this->assertNotNull($verified);
        $this->assertNotNull($unverified);
        $this->assertStringNotContainsString('not yet been confirmed by an accountant', $verified->markdown);
        $this->assertStringContainsString('not yet been confirmed by an accountant', $unverified->markdown);
    }

    public function test_the_response_letters_are_filled_from_the_request(): void
    {
        $tenant = $this->tenant('HU', 'Budapest Kft.');
        $request = $this->app->make(PrivacyRequests::class)->open($tenant->id, PrivacyRequestType::Erasure, 'customer', 7, 'email');

        $letters = $this->templates()->forTenant($tenant->id, TenantPrivacyTemplates::REQUEST_RESPONSES, 'en', $request);
        $generic = $this->templates()->forTenant($tenant->id, TenantPrivacyTemplates::REQUEST_RESPONSES, 'en');

        $this->assertNotNull($letters);
        $this->assertNotNull($generic);
        $this->assertStringContainsString('#'.$request->id, $letters->markdown);
        $this->assertStringContainsString($request->dueAt->toDateString(), $letters->markdown);
        $this->assertStringContainsString('Erasure', $letters->markdown);
        $this->assertStringContainsString('[Reference]', $generic->markdown);
        $this->assertStringNotContainsString('#'.$request->id, $generic->markdown);
    }

    public function test_the_letters_never_carry_the_subject_of_the_request(): void
    {
        $tenant = $this->tenant('HU', 'Budapest Kft.');
        $request = $this->app->make(PrivacyRequests::class)->open($tenant->id, PrivacyRequestType::Access, 'customer', 4242, 'email');

        $letters = $this->templates()->forTenant($tenant->id, TenantPrivacyTemplates::REQUEST_RESPONSES, 'hu', $request);

        $this->assertNotNull($letters);
        $this->assertStringNotContainsString('4242', $letters->markdown);
    }

    public function test_an_unknown_template_is_missing(): void
    {
        $tenant = $this->tenant('HU', 'Budapest Kft.');

        $this->assertNull($this->templates()->forTenant($tenant->id, 'dpa', 'hu'));
        $this->assertSame(TenantPrivacyTemplates::KEYS, $this->templates()->keys());
    }

    private function templates(): TenantPrivacyTemplates
    {
        return $this->app->make(TenantPrivacyTemplates::class);
    }

    private function tenant(string $country, string $legalName, ?string $state = null): Tenant
    {
        $tenant = Tenant::create(['name' => $legalName, 'country_code' => $country]);

        DB::table('core_tenant_profiles')->insert([
            'tenant_id' => $tenant->id,
            'company_type' => 'kft',
            'legal_name' => $legalName,
            'tax_number' => '12345678-2-42',
            'vat_status' => 'vat_registered',
            'headquarters_country' => $country,
            'headquarters_postal_code' => '1051',
            'headquarters_city' => 'Budapest',
            'headquarters_street_name' => 'Fő',
            'headquarters_street_type' => 'utca',
            'headquarters_house_number' => '1',
            'headquarters_state' => $state,
            'contact_name' => 'Owner',
            'contact_email' => 'contact@example.test',
            'invoice_notification_email' => 'invoices@example.test',
            'timezone' => 'Europe/Budapest',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $tenant;
    }
}
