<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Legal;

use FountainTrade\Core\Contracts\Legal\DataProcessingAgreement;
use FountainTrade\Core\Contracts\Legal\DpaAcceptances;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DpaAcceptancesTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create(['name' => 'Acme', 'country_code' => 'HU']);
        $this->profile($this->tenant);
    }

    public function test_a_tenant_has_no_acceptance_before_it_accepts(): void
    {
        $this->assertNull($this->acceptances()->current($this->tenant->id));
        $this->assertFalse($this->acceptances()->isCurrent($this->tenant->id));
    }

    public function test_accepting_records_the_version_regime_and_text_fingerprint(): void
    {
        $acceptance = $this->acceptances()->accept($this->tenant->id, null, 'hu', DpaAcceptances::SOURCE_SETTINGS);
        $document = $this->app->make(DataProcessingAgreement::class)->forTenant($this->tenant->id, 'hu');

        $this->assertNotNull($document);
        $this->assertSame('2026-12-07', $acceptance->version);
        $this->assertSame('eu', $acceptance->regime);
        $this->assertSame('eu', $acceptance->annex);
        $this->assertSame($document->hash, $acceptance->documentHash);
        $this->assertSame('settings', $acceptance->source);
        $this->assertTrue($this->acceptances()->isCurrent($this->tenant->id));
    }

    public function test_the_ip_is_stored_only_as_a_hash(): void
    {
        $this->acceptances()->accept($this->tenant->id, null, 'hu', DpaAcceptances::SOURCE_SETTINGS);

        $row = DB::table('core_dpa_acceptances')->first();

        $this->assertNotNull($row);
        $this->assertTrue($row->ip_hash === null || strlen((string) $row->ip_hash) === 64);
    }

    public function test_accepting_twice_keeps_a_single_record(): void
    {
        $first = $this->acceptances()->accept($this->tenant->id, null, 'hu', DpaAcceptances::SOURCE_REGISTRATION);
        $second = $this->acceptances()->accept($this->tenant->id, null, 'hu', DpaAcceptances::SOURCE_SETTINGS);

        $this->assertSame($first->id, $second->id);
        $this->assertSame('registration', $second->source);
        $this->assertSame(1, DB::table('core_dpa_acceptances')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'tenant.dpa.accepted')->count());
    }

    public function test_a_new_version_asks_for_a_new_acceptance_and_keeps_the_history(): void
    {
        $this->acceptances()->accept($this->tenant->id, null, 'hu', DpaAcceptances::SOURCE_REGISTRATION);

        config(['legal.documents.dpa.version' => '2027-01-15']);

        $this->assertFalse($this->acceptances()->isCurrent($this->tenant->id));

        $this->acceptances()->accept($this->tenant->id, null, 'hu', DpaAcceptances::SOURCE_SETTINGS);

        $versions = array_map(static fn ($acceptance): string => $acceptance->version, $this->acceptances()->history($this->tenant->id));

        $this->assertSame(['2027-01-15', '2026-12-07'], $versions);
        $this->assertTrue($this->acceptances()->isCurrent($this->tenant->id));
    }

    public function test_the_acceptance_is_audited_without_personal_data(): void
    {
        $this->acceptances()->accept($this->tenant->id, null, 'hu', DpaAcceptances::SOURCE_SETTINGS);

        $entry = DB::table('core_audit_logs')->where('action', 'tenant.dpa.accepted')->first();

        $this->assertNotNull($entry);
        $this->assertSame($this->tenant->id, (int) $entry->tenant_id);
        $this->assertStringNotContainsString('Acme', (string) $entry->context);
    }

    public function test_another_tenant_is_not_affected(): void
    {
        $other = Tenant::create(['name' => 'Other', 'country_code' => 'HU']);
        $this->profile($other);

        $this->acceptances()->accept($this->tenant->id, null, 'hu', DpaAcceptances::SOURCE_SETTINGS);

        $this->assertFalse($this->acceptances()->isCurrent($other->id));
        $this->assertSame([], $this->acceptances()->history($other->id));
    }

    private function acceptances(): DpaAcceptances
    {
        return $this->app->make(DpaAcceptances::class);
    }

    private function profile(Tenant $tenant): void
    {
        DB::table('core_tenant_profiles')->insert([
            'tenant_id' => $tenant->id,
            'company_type' => 'kft',
            'legal_name' => 'Acme Kft.',
            'vat_status' => 'vat_registered',
            'headquarters_country' => 'HU',
            'headquarters_postal_code' => '1051',
            'headquarters_city' => 'Budapest',
            'headquarters_street_name' => 'Fő',
            'contact_name' => 'Owner',
            'contact_email' => 'contact@example.test',
            'invoice_notification_email' => 'invoices@example.test',
            'timezone' => 'Europe/Budapest',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
