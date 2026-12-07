<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Legal;

use FountainTrade\Core\Contracts\Legal\DataProcessingAgreement;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DataProcessingAgreementTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_public_agreement_carries_the_three_annexes_and_all_jurisdiction_annexes(): void
    {
        $document = $this->agreement()->forPublic('hu');

        $this->assertNotNull($document);

        foreach (['1. melléklet', '2. melléklet', '3. melléklet', '4/A. melléklet', '4/B. melléklet', '4/C. melléklet'] as $heading) {
            $this->assertStringContainsString($heading, $document->html);
        }

        $this->assertSame(hash('sha256', $document->markdown), $document->hash);
    }

    public function test_the_english_agreement_is_translated(): void
    {
        $document = $this->agreement()->forPublic('en');

        $this->assertNotNull($document);
        $this->assertTrue($document->translated);
        $this->assertStringContainsString('Data Processing Agreement', $document->html);
        $this->assertStringContainsString('Annex 4/C', $document->html);
        $this->assertStringContainsString('December 7, 2026', $document->updatedAt);
    }

    public function test_a_hungarian_tenant_gets_the_eu_annex_only(): void
    {
        $tenant = $this->tenant('HU', 'Budapest Kft.');

        $document = $this->agreement()->forTenant($tenant->id, 'hu');

        $this->assertNotNull($document);
        $this->assertStringContainsString('4/A. melléklet', $document->html);
        $this->assertStringNotContainsString('4/B. melléklet', $document->html);
        $this->assertStringNotContainsString('4/C. melléklet', $document->html);
        $this->assertSame('eu', $this->agreement()->annexKeyForTenant($tenant->id));
    }

    public function test_a_british_tenant_gets_the_uk_annex(): void
    {
        $tenant = $this->tenant('GB', 'London Ltd');

        $document = $this->agreement()->forTenant($tenant->id, 'en');

        $this->assertNotNull($document);
        $this->assertStringContainsString('Annex 4/B', $document->html);
        $this->assertStringNotContainsString('Annex 4/A', $document->html);
        $this->assertSame('uk', $this->agreement()->annexKeyForTenant($tenant->id));
    }

    public function test_an_american_tenant_gets_the_us_annex(): void
    {
        $tenant = $this->tenant('US', 'Austin Inc', 'TX');

        $document = $this->agreement()->forTenant($tenant->id, 'en');

        $this->assertNotNull($document);
        $this->assertStringContainsString('Annex 4/C', $document->html);
        $this->assertSame('us', $this->agreement()->annexKeyForTenant($tenant->id));
    }

    public function test_a_country_outside_the_eu_uk_and_us_profiles_falls_back_to_the_eu_annex(): void
    {
        $tenant = $this->tenant('BR', 'Sao Paulo Ltda');

        $this->assertSame('eu', $this->agreement()->annexKeyForTenant($tenant->id));
    }

    public function test_the_tenant_copy_names_the_customer(): void
    {
        $tenant = $this->tenant('HU', 'Budapest Kft.');

        $document = $this->agreement()->forTenant($tenant->id, 'hu');

        $this->assertNotNull($document);
        $this->assertStringContainsString('Budapest Kft.', $document->html);
        $this->assertStringContainsString('1051, Budapest, Fő utca 1, HU', $document->markdown);
        $this->assertStringContainsString('contact@example.test', $document->markdown);
        $this->assertStringNotContainsString('{{customer.', $document->markdown);
    }

    public function test_an_unreviewed_copy_is_headed_as_a_draft_and_a_reviewed_one_as_effective(): void
    {
        $tenant = $this->tenant('HU', 'Budapest Kft.');

        $draft = $this->agreement()->forTenant($tenant->id, 'hu');

        $this->assertNotNull($draft);
        $this->assertStringContainsString('Tervezet kelte: ', $draft->markdown);
        $this->assertStringNotContainsString('Hatályos: ', $draft->markdown);

        config(['legal.reviewed' => true]);
        $reviewed = $this->agreement()->forTenant($tenant->id, 'hu');

        $this->assertNotNull($reviewed);
        $this->assertStringContainsString('Hatályos: ', $reviewed->markdown);
        $this->assertStringNotContainsString('Tervezet kelte', $reviewed->markdown);
    }

    public function test_the_public_copy_keeps_the_customer_placeholders(): void
    {
        $document = $this->agreement()->forPublic('hu');

        $this->assertNotNull($document);
        $this->assertStringContainsString('[A Megrendelő teljes neve]', $document->html);
    }

    public function test_the_text_fingerprint_follows_the_content(): void
    {
        $first = $this->tenant('HU', 'Alpha Kft.');
        $second = $this->tenant('HU', 'Beta Kft.');

        $a = $this->agreement()->forTenant($first->id, 'hu');
        $b = $this->agreement()->forTenant($second->id, 'hu');

        $this->assertNotNull($a);
        $this->assertNotNull($b);
        $this->assertNotSame($a->hash, $b->hash);
    }

    private function agreement(): DataProcessingAgreement
    {
        return $this->app->make(DataProcessingAgreement::class);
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
