<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Offline;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Tenancy\TenantAccess;
use FountainTrade\Core\Contracts\Tenancy\TenantAccessMode;
use FountainTrade\Pos\Models\Device;
use FountainTrade\Pos\Models\Sale;
use FountainTrade\Pos\Tests\Concerns\InteractsWithOfflineDevices;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DeviceApiTest extends TestCase
{
    use InteractsWithOfflineDevices;
    use InteractsWithPosTenants;
    use RefreshDatabase;

    public function test_a_manager_registers_a_device_and_the_device_pairs_with_the_one_time_code(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->enableFeature('pos.offline');

        $created = $this->actingAs($manager)
            ->postJson(route('pos.devices.store'), ['name' => 'Front till', 'location_id' => $locationId])
            ->assertCreated()
            ->assertJsonPath('device.number', 1)
            ->assertJsonPath('device.status', 'unpaired')
            ->assertJsonPath('device.receipt_prefix', 'FT-D01-');

        $code = (string) $created->json('pairing_code');
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $code);
        $this->assertNull(DB::table('pos_devices')->value('token_hash'));
        $this->assertNotSame($code, DB::table('pos_devices')->value('pairing_code_hash'));

        $paired = $this->postJson(route('pos.api.pair'), ['code' => strtolower(substr($code, 0, 4).'-'.substr($code, 4))])
            ->assertCreated()
            ->assertJsonPath('device.number', 1)
            ->assertJsonPath('device.location_id', $locationId)
            ->assertJsonPath('device.window_hours', 12);

        $token = (string) $paired->json('token');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token);
        $this->assertSame(hash('sha256', $token), DB::table('pos_devices')->value('token_hash'));
        $this->assertNull(DB::table('pos_devices')->value('pairing_code_hash'));

        $this->postJson(route('pos.api.pair'), ['code' => $code])->assertStatus(422)->assertJsonPath('code', 'invalid_code');

        $this->getJson(route('pos.api.ping'), ['Authorization' => 'Bearer '.$token])
            ->assertOk()
            ->assertJsonPath('device.number', 1);

        $this->assertSame(2, DB::table('core_audit_logs')->whereIn('action', ['pos.device.created', 'pos.device.paired'])->count());
    }

    public function test_an_expired_pairing_code_is_rejected(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->enableFeature('pos.offline');

        $code = (string) $this->actingAs($manager)
            ->postJson(route('pos.devices.store'), ['name' => 'Front till', 'location_id' => $locationId])
            ->json('pairing_code');

        $this->travel(16)->minutes();

        $this->postJson(route('pos.api.pair'), ['code' => $code])->assertStatus(422);
    }

    public function test_the_device_api_needs_a_valid_token_and_ignores_the_web_session(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->enableFeature('pos.offline');
        [, $token] = $this->pairedDevice($tenantId, $locationId);

        $this->getJson(route('pos.api.ping'))->assertUnauthorized();
        $this->getJson(route('pos.api.ping'), ['Authorization' => 'Bearer '.str_repeat('a', 64)])->assertUnauthorized();
        $this->getJson(route('pos.api.ping'), ['Authorization' => 'Bearer not-a-token'])->assertUnauthorized();
        $this->getJson(route('pos.index'), ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
        $this->actingAs($manager)->getJson(route('pos.api.ping'))->assertUnauthorized();
    }

    public function test_a_suspended_workspace_stops_the_device_without_dropping_the_queue(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->enableFeature('pos.offline');
        [, $token] = $this->pairedDevice($tenantId, $locationId);

        DB::table('tenants')->where('id', $tenantId)->update(['status' => 'suspended']);

        $this->apiPost('pos.api.sales.store', $token, $this->offlineSale(1))
            ->assertStatus(503)
            ->assertJsonPath('code', 'tenant_suspended');
        $this->getJson(route('pos.api.ping'), ['Authorization' => 'Bearer '.$token])->assertStatus(503);
        $this->assertSame(0, DB::table('pos_sales')->count());

        DB::table('tenants')->where('id', $tenantId)->update(['status' => 'active']);

        $this->apiPost('pos.api.sales.store', $token, $this->offlineSale(1))->assertCreated();
    }

    public function test_the_read_only_mode_blocks_device_writes_but_not_reads(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->enableFeature('pos.offline');
        $this->enableFeature(TenantAccess::ENFORCEMENT_FLAG);
        [, $token] = $this->pairedDevice($tenantId, $locationId);

        $this->app->make(TenantAccess::class)->set($tenantId, TenantAccessMode::ReadOnly, 'test');

        $this->apiPost('pos.api.sales.store', $token, $this->offlineSale(1))
            ->assertStatus(503)
            ->assertJsonPath('code', 'billing_read_only');
        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->getJson(route('pos.api.ping'), ['Authorization' => 'Bearer '.$token])->assertOk();
    }

    public function test_a_disabled_pos_module_stops_the_device(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->enableFeature('pos.offline');
        [, $token] = $this->pairedDevice($tenantId, $locationId);

        $this->app->make(Entitlements::class)->disableModuleForTenant($tenantId, 'pos');

        $this->apiPost('pos.api.sales.store', $token, $this->offlineSale(1))
            ->assertStatus(503)
            ->assertJsonPath('code', 'module_not_entitled');
        $this->assertSame(0, DB::table('pos_sales')->count());
    }

    public function test_a_device_whose_pairing_user_left_the_workspace_is_rejected(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->enableFeature('pos.offline');
        [$device, $token] = $this->pairedDevice($tenantId, $locationId);

        $this->getJson(route('pos.api.ping'), ['Authorization' => 'Bearer '.$token])->assertOk();

        DB::table('core_tenant_user')->where('tenant_id', $tenantId)->where('user_id', $device->paired_by)->delete();
        DB::table('core_model_has_roles')->where('tenant_id', $tenantId)->where('model_id', $device->paired_by)->delete();
        $this->app->make(TenantPermissions::class)->forget();

        $this->apiPost('pos.api.sales.store', $token, $this->offlineSale(1))
            ->assertUnauthorized()
            ->assertJsonPath('code', 'device_not_permitted');
        $this->assertSame(0, DB::table('pos_sales')->count());
    }

    public function test_a_revoked_device_token_stops_working(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->enableFeature('pos.offline');
        [$device, $token] = $this->pairedDevice($tenantId, $locationId);

        $this->getJson(route('pos.api.ping'), ['Authorization' => 'Bearer '.$token])->assertOk();

        $this->actAsTenant($tenantId);
        $this->actingAs($manager)
            ->deleteJson(route('pos.devices.revoke', ['device' => $device->id]))
            ->assertOk()
            ->assertJsonPath('device.status', 'revoked');

        $this->getJson(route('pos.api.ping'), ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'pos.device.revoked')->count());

        $code = (string) $this->actingAs($manager)
            ->postJson(route('pos.devices.pairing-code', ['device' => $device->id]))
            ->assertOk()
            ->json('pairing_code');
        $fresh = $this->postJson(route('pos.api.pair'), ['code' => $code])->assertCreated()->json('token');

        $this->assertNotSame($token, $fresh);
        $this->getJson(route('pos.api.ping'), ['Authorization' => 'Bearer '.$fresh])->assertOk();
    }

    public function test_the_device_management_needs_the_permission_and_the_flag(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $cashier = $this->addTenantMember($tenantId, SystemRole::Cashier);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)->getJson(route('pos.devices.index'))->assertNotFound();

        $this->enableFeature('pos.offline');
        $this->actingAs($manager)->getJson(route('pos.devices.index'))->assertOk();
        $this->actingAs($cashier)->getJson(route('pos.devices.index'))->assertForbidden();
        $this->actingAs($cashier)
            ->postJson(route('pos.devices.store'), ['name' => 'x', 'location_id' => $locationId])
            ->assertForbidden();
        $this->actingAs($cashier)->getJson(route('pos.conflicts.index'))->assertForbidden();
    }

    public function test_the_api_is_not_found_for_a_tenant_without_the_flag(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        [, $token] = $this->pairedDevice($tenantId, $locationId);

        $this->getJson(route('pos.api.ping'), ['Authorization' => 'Bearer '.$token])->assertNotFound();
        $this->enableFeature('pos.offline');
        $this->getJson(route('pos.api.ping'), ['Authorization' => 'Bearer '.$token])->assertOk();
    }

    public function test_device_numbers_run_per_tenant_and_devices_do_not_leak_across_tenants(): void
    {
        [$tenantA, $managerA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB, $managerB] = $this->tenantWithMember(SystemRole::Manager);
        $locationA = $this->createLocation($tenantA);
        $locationB = $this->createLocation($tenantB);
        $this->enableFeature('pos.offline');

        [$first] = $this->pairedDevice($tenantA, $locationA, 'A1');
        [$second] = $this->pairedDevice($tenantA, $locationA, 'A2');
        [$other, $otherToken] = $this->pairedDevice($tenantB, $locationB, 'B1');

        $this->assertSame([1, 2, 1], [$first->device_number, $second->device_number, $other->device_number]);

        $this->actAsTenant($tenantB);
        $listed = $this->actingAs($managerB)->getJson(route('pos.devices.index'))->assertOk()->json('devices');
        $this->assertCount(1, $listed);
        $this->assertSame('B1', $listed[0]['name']);

        $this->actAsTenant($tenantA);
        $this->actingAs($managerA)
            ->deleteJson(route('pos.devices.revoke', ['device' => $other->id]))
            ->assertNotFound();

        $this->getJson(route('pos.api.ping'), ['Authorization' => 'Bearer '.$otherToken])->assertOk();
    }

    public function test_pairing_is_not_found_while_the_flag_is_off_and_keeps_the_code(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $locationId = $this->createLocation($tenantId);
        $this->actAsTenant($tenantId);
        $this->enableFeature('pos.offline');

        $code = (string) $this->actingAs($manager)
            ->postJson(route('pos.devices.store'), ['name' => 'Front till', 'location_id' => $locationId])
            ->json('pairing_code');

        $this->disableFeature('pos.offline');
        $this->postJson(route('pos.api.pair'), ['code' => $code])->assertNotFound();
        $this->assertNull(DB::table('pos_devices')->value('token_hash'));

        $this->enableFeature('pos.offline');
        $this->postJson(route('pos.api.pair'), ['code' => $code])->assertCreated();
    }

    public function test_the_pairing_endpoint_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson(route('pos.api.pair'), ['code' => 'ABCDEFGH'])->assertStatus(422);
        }

        $this->postJson(route('pos.api.pair'), ['code' => 'ABCDEFGH'])->assertStatus(429);
    }

    public function test_a_posted_tenant_id_is_ignored_and_the_sale_belongs_to_the_device_tenant(): void
    {
        [$tenantA] = $this->tenantWithMember(SystemRole::Manager);
        [$tenantB] = $this->tenantWithMember(SystemRole::Manager);
        $locationA = $this->createLocation($tenantA);
        $this->enableFeature('pos.offline');
        [, $token] = $this->pairedDevice($tenantA, $locationA);

        $this->apiPost('pos.api.sales.store', $token, $this->offlineSale(1, ['tenant_id' => $tenantB, 'location_id' => 999]))
            ->assertCreated();

        $this->assertSame(1, Sale::withoutTenantScope()->where('tenant_id', $tenantA)->count());
        $this->assertSame(0, Sale::withoutTenantScope()->where('tenant_id', $tenantB)->count());
        $this->assertSame($locationA, (int) DB::table('pos_sales')->value('location_id'));
        $this->assertSame(1, Device::withoutTenantScope()->where('tenant_id', $tenantA)->count());
    }
}
