<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Privacy;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithAuditLog;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PersonalDataAccessPagesTest extends TestCase
{
    use InteractsWithAuditLog;
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['core.members', 'core.tenant-settings', 'core.audit-log'] as $flag) {
            $this->enableFeature($flag);
        }

        $this->tenant = Tenant::create(['name' => 'Pages Store']);
        $this->profile($this->tenant);
        $this->actAsTenant($this->tenant);
    }

    public function test_viewing_the_members_records_a_listing(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->memberWithRole($this->tenant, SystemRole::Cashier);

        $this->actingAs($owner)->getJson(route('core.members.index'))->assertOk();

        $row = $this->auditRow('privacy.access.listed');
        $context = $this->auditContext($row);

        $this->assertSame('core_member', $row['subject_type']);
        $this->assertSame($owner->id, (int) $row['actor_id']);
        $this->assertSame(2, $context['count']);
        $this->assertSame('member_management', $context['purpose']);
    }

    public function test_viewing_the_workspace_profile_records_a_view_of_the_profile(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->get(route('core.tenant-settings.show'))->assertOk();

        $row = $this->auditRow('privacy.access.viewed');

        $this->assertSame('core_tenant_profile', $row['subject_type']);
        $this->assertSame((string) $this->tenant->id, $row['subject_id']);
        $this->assertSame('workspace_settings', $this->auditContext($row)['purpose']);
    }

    public function test_the_access_entries_are_visible_in_the_audit_page_of_their_own_tenant_only(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->actingAs($owner)->getJson(route('core.members.index'))->assertOk();

        $other = Tenant::create(['name' => 'Other Store']);
        $this->profile($other);
        $otherOwner = $this->memberWithRole($other, SystemRole::Owner);
        $this->actAsTenant($other);

        $response = $this->actingAs($otherOwner)->getJson(route('core.audit.index', ['action' => 'privacy.access.listed']))->assertOk();

        $this->assertSame([], $response->json('entries'));
    }

    private function profile(Tenant $tenant): void
    {
        DB::table('core_tenant_profiles')->insert([
            'tenant_id' => $tenant->id,
            'company_type' => 'kft',
            'legal_name' => 'Test Kft.',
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
