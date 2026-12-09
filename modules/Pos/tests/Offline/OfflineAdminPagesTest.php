<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Offline;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Models\Device;
use FountainTrade\Pos\Models\OfflineConflict;
use FountainTrade\Pos\Offline\OfflineSynchronizer;
use FountainTrade\Pos\Tests\Concerns\InteractsWithOfflineDevices;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class OfflineAdminPagesTest extends TestCase
{
    use InteractsWithOfflineDevices;
    use InteractsWithPosTenants;
    use RefreshDatabase;

    private int $tenantId;

    private int $locationId;

    private User $manager;

    private Device $device;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-08 12:00:00');
        [$this->tenantId, $this->manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->locationId = $this->createLocation($this->tenantId);
        $this->enableFeature('pos.offline');
        [$this->device, $this->token] = $this->pairedDevice($this->tenantId, $this->locationId, 'Counter 1');
        $this->actAsTenant($this->tenantId);
    }

    public function test_the_devices_page_lists_devices_with_their_location_and_active_locations(): void
    {
        $this->actingAs($this->manager)->get(route('pos.devices.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('pos/Devices')
                ->has('devices', 1)
                ->where('devices.0.name', 'Counter 1')
                ->where('devices.0.status', 'paired')
                ->where('devices.0.receipt_prefix', 'FT-D01-')
                ->where('devices.0.location_name', fn (?string $name): bool => $name !== null && $name !== '')
                ->has('locations', 1)
                ->where('pairing', null));
    }

    public function test_creating_a_device_redirects_and_shows_the_code_only_once(): void
    {
        $this->actingAs($this->manager)
            ->from(route('pos.devices.index'))
            ->post(route('pos.devices.store'), ['name' => 'Counter 2', 'location_id' => $this->locationId])
            ->assertRedirect(route('pos.devices.index'));

        $first = $this->actingAs($this->manager)->get(route('pos.devices.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('devices', 2)
                ->where('pairing.device_name', 'Counter 2')
                ->where('pairing.code', fn (string $code): bool => preg_match('/^[A-HJ-NP-Z2-9]{8}$/', $code) === 1)
                ->where('pairing.expires_in_minutes', 15));
        $first->assertOk();

        $this->actingAs($this->manager)->get(route('pos.devices.index'))
            ->assertInertia(fn (Assert $page) => $page->where('pairing', null));
    }

    public function test_an_unknown_location_is_a_validation_error_on_the_page_flow(): void
    {
        $this->actingAs($this->manager)
            ->from(route('pos.devices.index'))
            ->post(route('pos.devices.store'), ['name' => 'Counter 2', 'location_id' => 999999])
            ->assertRedirect(route('pos.devices.index'))
            ->assertSessionHasErrors('location_id');

        $this->assertSame(1, Device::query()->count());
    }

    public function test_a_new_code_and_a_revoke_redirect_back_to_the_devices_page(): void
    {
        $this->actingAs($this->manager)
            ->post(route('pos.devices.pairing-code', ['device' => $this->device->id]))
            ->assertRedirect(route('pos.devices.index'));

        $this->actingAs($this->manager)->get(route('pos.devices.index'))
            ->assertInertia(fn (Assert $page) => $page->where('pairing.device_id', $this->device->id));

        $this->actingAs($this->manager)
            ->delete(route('pos.devices.revoke', ['device' => $this->device->id]))
            ->assertRedirect(route('pos.devices.index'));

        $this->assertNotNull($this->device->refresh()->revoked_at);
        $this->actingAs($this->manager)->get(route('pos.devices.index'))
            ->assertInertia(fn (Assert $page) => $page->where('devices.0.status', 'revoked'));
    }

    public function test_the_pages_need_the_permission(): void
    {
        $cashier = $this->addTenantMember($this->tenantId, SystemRole::Cashier);

        $this->actingAs($cashier)->get(route('pos.devices.index'))->assertForbidden();
        $this->actingAs($cashier)->get(route('pos.conflicts.index'))->assertForbidden();

    }

    public function test_the_conflicts_page_lists_pending_conflicts_with_the_device_name(): void
    {
        $conflictId = $this->conflict(1);

        $this->actingAs($this->manager)->get(route('pos.conflicts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('pos/Conflicts')
                ->where('status', 'pending')
                ->where('pending_count', 1)
                ->has('conflicts', 1)
                ->where('conflicts.0.id', $conflictId)
                ->where('conflicts.0.device_name', 'Counter 1')
                ->where('conflicts.0.reason', 'clock_in_future')
                ->where('conflicts.0.acceptable', true)
                ->where('conflicts.0.payload.receipt_number', 'FT-D01-000001')
                ->missing('conflicts.0.payload.receipt_token'));

        $this->actingAs($this->manager)->get(route('pos.conflicts.index', ['status' => 'accepted']))
            ->assertInertia(fn (Assert $page) => $page->where('status', 'accepted')->has('conflicts', 0)->where('pending_count', 1));
    }

    public function test_accepting_and_rejecting_from_the_page_redirect_and_resolve(): void
    {
        $acceptable = $this->conflict(1);
        $rejected = $this->conflict(2);

        $this->actingAs($this->manager)
            ->post(route('pos.conflicts.reject', ['conflict' => $rejected]), ['note' => 'Clock was wrong'])
            ->assertRedirect(route('pos.conflicts.index'));

        $this->actingAs($this->manager)
            ->post(route('pos.conflicts.accept', ['conflict' => $acceptable]))
            ->assertRedirect(route('pos.conflicts.index'));

        $this->assertSame('rejected', OfflineConflict::query()->findOrFail($rejected)->status->value);
        $this->assertSame('accepted', OfflineConflict::query()->findOrFail($acceptable)->status->value);

        $this->actingAs($this->manager)->get(route('pos.conflicts.index', ['status' => 'accepted']))
            ->assertInertia(fn (Assert $page) => $page->has('conflicts', 1)->where('conflicts.0.sale_id', fn (mixed $id): bool => is_int($id) && $id > 0));
    }

    public function test_resolving_twice_from_the_page_only_flashes_an_error(): void
    {
        $conflictId = $this->conflict(1);

        $this->actingAs($this->manager)->post(route('pos.conflicts.reject', ['conflict' => $conflictId]))->assertRedirect();
        $this->actingAs($this->manager)->post(route('pos.conflicts.reject', ['conflict' => $conflictId]))
            ->assertRedirect(route('pos.conflicts.index'));

        $this->assertSame('rejected', OfflineConflict::query()->findOrFail($conflictId)->status->value);
    }

    public function test_a_double_accept_writes_one_audit_row_and_one_sale(): void
    {
        $conflictId = $this->conflict(1);
        $sync = $this->app->make(OfflineSynchronizer::class);
        $first = OfflineConflict::query()->findOrFail($conflictId);
        $second = OfflineConflict::query()->findOrFail($conflictId);

        $this->assertNotNull($sync->accept($first, $this->manager->id));
        $this->assertNull($sync->accept($second, $this->manager->id));

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'pos.offline.conflict_accepted')->count());
        $this->assertSame(1, DB::table('pos_sales')->count());
        $this->assertSame('accepted', OfflineConflict::query()->findOrFail($conflictId)->status->value);
    }

    public function test_a_stale_reject_after_an_accept_changes_nothing(): void
    {
        $conflictId = $this->conflict(1);
        $sync = $this->app->make(OfflineSynchronizer::class);
        $stale = OfflineConflict::query()->findOrFail($conflictId);

        $this->assertNotNull($sync->accept(OfflineConflict::query()->findOrFail($conflictId), $this->manager->id));
        $this->assertFalse($sync->reject($stale, $this->manager->id, 'late'));

        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'pos.offline.conflict_rejected')->count());
        $this->assertSame('accepted', OfflineConflict::query()->findOrFail($conflictId)->status->value);
    }

    public function test_an_accept_that_lost_the_race_to_a_reject_creates_no_sale(): void
    {
        $conflictId = $this->conflict(1);
        $sync = $this->app->make(OfflineSynchronizer::class);
        $stale = OfflineConflict::query()->findOrFail($conflictId);

        $this->assertTrue($sync->reject(OfflineConflict::query()->findOrFail($conflictId), $this->manager->id, 'no'));
        $this->assertNull($sync->accept($stale, $this->manager->id));

        $this->assertSame(0, DB::table('pos_sales')->count());
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'pos.offline.conflict_accepted')->count());
        $this->assertSame('rejected', OfflineConflict::query()->findOrFail($conflictId)->status->value);
    }

    public function test_the_redirect_keeps_the_status_filter_of_the_page(): void
    {
        $conflictId = $this->conflict(1);
        $filtered = route('pos.conflicts.index', ['status' => 'rejected']);

        $this->actingAs($this->manager)->from($filtered)
            ->post(route('pos.conflicts.reject', ['conflict' => $conflictId]))
            ->assertRedirect($filtered);
        $this->actingAs($this->manager)->from($filtered)
            ->post(route('pos.conflicts.accept', ['conflict' => $conflictId]))
            ->assertRedirect($filtered);
    }

    public function test_the_conflicts_page_carries_the_offline_window_hours(): void
    {
        $this->actingAs($this->manager)->get(route('pos.conflicts.index'))
            ->assertInertia(fn (Assert $page) => $page->where('window_hours', OfflineSynchronizer::WINDOW_HOURS));
    }

    public function test_the_json_api_keeps_its_shape_for_the_new_serialisation(): void
    {
        $this->conflict(1);

        $this->actingAs($this->manager)->getJson(route('pos.conflicts.index'))
            ->assertOk()
            ->assertJsonPath('conflicts.0.device_name', 'Counter 1');
        $this->actingAs($this->manager)->getJson(route('pos.devices.index'))
            ->assertOk()
            ->assertJsonPath('devices.0.name', 'Counter 1');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function conflict(int $sequence, array $overrides = []): int
    {
        $payload = $this->offlineSale($sequence, ['device_completed_at' => now()->addHour()->toIso8601String(), ...$overrides]);

        return (int) $this->apiPost('pos.api.sales.store', $this->token, $payload)
            ->assertAccepted()
            ->json('conflict.id');
    }
}
