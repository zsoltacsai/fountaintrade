<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Legal\DpaAcceptances;
use FountainTrade\Core\Contracts\Tenancy\TenantAccess;
use FountainTrade\Core\Contracts\Tenancy\TenantAccessMode;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ReadOnlyModeAllowedRoutesTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['core.members', 'core.tenant-lifecycle', 'core.privacy-requests', 'core.tenant-settings', 'billing.enforcement'] as $flag) {
            $this->enableFeature($flag);
        }

        $this->tenant = Tenant::create(['name' => 'Locked Store', 'country_code' => 'HU']);
        $this->profile($this->tenant);
        $this->actAsTenant($this->tenant);
        $this->app->make(TenantAccess::class)->set($this->tenant->id, TenantAccessMode::ReadOnly, 'billing:test');
    }

    public function test_the_workspace_export_and_the_deletion_request_stay_available(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->postJson(route('core.tenant-lifecycle.export.request'))->assertStatus(202);
        $this->actingAs($owner)->postJson(route('core.tenant-lifecycle.deletion.request'), ['password' => 'password'])->assertStatus(202);
        $this->actingAs($owner)->deleteJson(route('core.tenant-lifecycle.deletion.cancel'))->assertOk();

        $this->assertSame(2, DB::table('core_tenant_lifecycle_requests')->where('tenant_id', $this->tenant->id)->count());
    }

    public function test_a_data_subject_request_can_still_be_handled(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->postJson(route('core.privacy-requests.store'), [
            'type' => 'access', 'subject_type' => 'customer', 'subject_id' => 999999, 'channel' => 'email',
        ])->assertNotFound();
    }

    public function test_the_data_processing_agreement_can_still_be_accepted(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)->post(route('core.tenant-settings.dpa.accept'))->assertRedirect();

        $this->assertNotNull($this->app->make(DpaAcceptances::class)->current($this->tenant->id));
    }

    public function test_other_changes_stay_blocked(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);

        $this->actingAs($owner)
            ->patchJson(route('core.tenant-settings.update'), ['name' => 'Renamed'])
            ->assertForbidden()
            ->assertJsonPath('code', 'billing_read_only');
    }

    private function profile(Tenant $tenant): void
    {
        DB::table('core_tenant_profiles')->insert([
            'tenant_id' => $tenant->id,
            'company_type' => 'company',
            'legal_name' => 'Locked Store Ltd.',
            'vat_status' => 'general',
            'headquarters_country' => 'HU',
            'headquarters_postal_code' => '6720',
            'headquarters_city' => 'Szeged',
            'headquarters_street_name' => 'Kárász',
            'contact_name' => 'Contact Person',
            'contact_email' => 'contact@locked.example',
            'invoice_notification_email' => 'billing@locked.example',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
