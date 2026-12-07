<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AdminTenantAccessAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_platform_administrator_viewing_a_tenant_leaves_an_entry_in_the_tenant_audit(): void
    {
        config(['platform.admins' => ['admin@example.com']]);

        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
            'two_factor_secret' => 'secret',
            'two_factor_confirmed_at' => now(),
        ]);
        $tenant = Tenant::create(['name' => 'Corner Shop']);

        $this->actingAs($admin)->get('/admin/tenants/'.$tenant->id)->assertOk();

        $row = DB::table('core_audit_logs')->where('action', 'privacy.access.viewed')->first();

        $this->assertNotNull($row);
        $this->assertSame($tenant->id, (int) $row->tenant_id);
        $this->assertSame($admin->id, (int) $row->actor_id);
        $this->assertSame('core_tenant_profile', $row->subject_type);
        $this->assertStringContainsString('platform_administration', (string) $row->context);
    }

    public function test_a_regular_user_cannot_view_a_tenant_and_leaves_no_entry(): void
    {
        $user = User::factory()->create(['email' => 'user@example.com']);
        $tenant = Tenant::create(['name' => 'Corner Shop']);

        $this->actingAs($user)->get('/admin/tenants/'.$tenant->id)->assertForbidden();

        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'privacy.access.viewed')->count());
    }
}
