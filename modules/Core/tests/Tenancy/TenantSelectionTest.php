<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Tenancy;

use App\Models\User;
use FountainTrade\Core\Authorization\PermissionCatalog;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantMembershipStatus;
use FountainTrade\Core\Contracts\Tenancy\TenantStatus;
use FountainTrade\Core\Events\TenantSwitched;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantUser;
use FountainTrade\Core\Tenancy\TenantSelector;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use FountainTrade\Core\Tests\Tenancy\Fixtures\SelectedTenantRecordingJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class TenantSelectionTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.members');
        $this->enableFeature('core.tenant-settings');
        $this->tenantA = Tenant::create(['name' => 'Alpha Store', 'settings' => ['locale' => 'hu']]);
        $this->tenantB = Tenant::create(['name' => 'Beta Store', 'settings' => ['locale' => 'en']]);
        SelectedTenantRecordingJob::$tenantIds = [];
    }

    public function test_a_user_without_a_tenant_sees_the_empty_state_after_login(): void
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))->assertRedirect(route('core.tenants.index'));
        $this->get(route('core.tenants.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('core/SelectTenant')
                ->where('tenants', [])
                ->where('tenancy.current', null)
                ->where('tenancy.tenants', []));
        $this->getJson(route('core.members.index'))
            ->assertConflict()
            ->assertExactJson(['message' => __('core::tenancy.selection_required')]);
    }

    public function test_a_user_with_one_tenant_gets_it_selected_automatically(): void
    {
        Event::fake([TenantSwitched::class]);
        $user = $this->memberWithRole($this->tenantA, SystemRole::Manager);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('tenancy.current', ['id' => $this->tenantA->id, 'name' => 'Alpha Store'])
                ->where('tenancy.tenants', [['id' => $this->tenantA->id, 'name' => 'Alpha Store', 'current' => true]]));

        Event::assertDispatchedTimes(TenantSwitched::class, 1);
        Event::assertDispatched(TenantSwitched::class, fn (TenantSwitched $event): bool => $event->tenantId === $this->tenantA->id
            && $event->userId === $user->id
            && $event->automatic
            && $event->previousTenantId === null);
    }

    public function test_a_user_with_two_tenants_chooses_after_login_and_the_last_used_one_is_remembered(): void
    {
        Event::fake([TenantSwitched::class]);
        $user = $this->memberWithRole($this->tenantA, SystemRole::Manager);
        $this->joinTenant($this->tenantB, $user, SystemRole::Accountant);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->get(route('dashboard'))->assertRedirect(route('core.tenants.index'));
        $this->get(route('core.tenants.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('core/SelectTenant')
                ->where('tenants', [
                    ['id' => $this->tenantA->id, 'name' => 'Alpha Store', 'current' => false, 'last_used' => false],
                    ['id' => $this->tenantB->id, 'name' => 'Beta Store', 'current' => false, 'last_used' => false],
                ])
                ->where('tenancy.current', null));
        Event::assertNotDispatched(TenantSwitched::class);

        $this->post(route('core.tenants.switch', ['tenant' => $this->tenantB->id]))
            ->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();

        Event::assertDispatched(TenantSwitched::class, fn (TenantSwitched $event): bool => $event->tenantId === $this->tenantB->id
            && ! $event->automatic
            && $event->previousTenantId === null);
        $this->assertNotNull(TenantUser::query()->where('tenant_id', $this->tenantB->id)->where('user_id', $user->id)->value('last_selected_at'));

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->get(route('dashboard'))->assertRedirect(route('core.tenants.index'));
        $this->get(route('core.tenants.index'))
            ->assertInertia(fn (Assert $page): Assert => $page->where('tenants', [
                ['id' => $this->tenantB->id, 'name' => 'Beta Store', 'current' => false, 'last_used' => true],
                ['id' => $this->tenantA->id, 'name' => 'Alpha Store', 'current' => false, 'last_used' => false],
            ]));
    }

    public function test_a_new_login_drops_the_previous_selection(): void
    {
        $user = $this->memberWithRole($this->tenantA, SystemRole::Manager);
        $this->joinTenant($this->tenantB, $user, SystemRole::Manager);
        $this->actAsTenant($this->tenantA);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

        $this->assertNull(session(TenantSelector::SESSION_KEY));
        $this->get(route('dashboard'))->assertRedirect(route('core.tenants.index'));
    }

    public function test_switching_changes_the_data_the_permissions_and_the_shared_props(): void
    {
        $user = $this->memberWithRole($this->tenantA, SystemRole::Manager);
        $this->joinTenant($this->tenantB, $user, SystemRole::Accountant);
        $catalog = $this->app->make(PermissionCatalog::class);

        $this->actingAs($user)
            ->post(route('core.tenants.switch', ['tenant' => $this->tenantA->id]))
            ->assertRedirect()
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => trans('core::tenancy.switched', ['name' => 'Alpha Store'], 'hu')]);
        $selectionA = session(TenantSelector::SESSION_KEY)['key'] ?? null;

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('tenancy.current', ['id' => $this->tenantA->id, 'name' => 'Alpha Store'])
                ->where('tenancy.selection', $selectionA)
                ->where('tenancy.tenants', [
                    ['id' => $this->tenantA->id, 'name' => 'Alpha Store', 'current' => true],
                    ['id' => $this->tenantB->id, 'name' => 'Beta Store', 'current' => false],
                ])
                ->where('auth.permissions', $catalog->grantsFor(SystemRole::Manager))
                ->where('i18n.locale', 'hu'));
        $this->actingAs($user)->getJson(route('core.tenant-settings.show'))->assertOk()->assertJsonPath('tenant.name', 'Alpha Store');
        $this->actingAs($user)->getJson(route('core.members.index'))->assertOk();

        $sessionId = session()->getId();
        $csrfToken = session()->token();

        $this->actingAs($user)
            ->post(route('core.tenants.switch', ['tenant' => $this->tenantB->id]))
            ->assertRedirect(route('dashboard'))
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => trans('core::tenancy.switched', ['name' => 'Beta Store'], 'en')]);

        $this->assertNotSame($sessionId, session()->getId());
        $this->assertNotSame($csrfToken, session()->token());
        $selectionB = session(TenantSelector::SESSION_KEY)['key'] ?? null;
        $this->assertIsString($selectionB);
        $this->assertNotSame($selectionA, $selectionB);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('tenancy.current', ['id' => $this->tenantB->id, 'name' => 'Beta Store'])
                ->where('tenancy.selection', $selectionB)
                ->where('auth.permissions', $catalog->grantsFor(SystemRole::Accountant))
                ->where('i18n.locale', 'en'));
        $this->assertSame($this->tenantB->id, $this->app->make(PermissionRegistrar::class)->getPermissionsTeamId());
        $this->actingAs($user)->getJson(route('core.tenant-settings.show'))->assertOk()->assertJsonPath('tenant.name', 'Beta Store');
        $this->actingAs($user)->getJson(route('core.members.index'))->assertForbidden();
    }

    public function test_switching_to_a_foreign_or_unknown_tenant_is_not_found_and_keeps_the_selection(): void
    {
        $user = $this->memberWithRole($this->tenantA, SystemRole::Manager);
        $foreign = Tenant::create(['name' => 'Foreign Store']);
        $suspendedMembership = Tenant::create(['name' => 'Suspended Membership']);
        $this->joinTenant($suspendedMembership, $user, SystemRole::Manager);
        TenantUser::query()->where('tenant_id', $suspendedMembership->id)->update(['status' => TenantMembershipStatus::Suspended->value]);
        $suspendedTenant = Tenant::create(['name' => 'Suspended Tenant', 'status' => TenantStatus::Suspended]);
        $this->joinTenant($suspendedTenant, $user, SystemRole::Manager);
        $deletedTenant = Tenant::create(['name' => 'Deleted Tenant']);
        $this->joinTenant($deletedTenant, $user, SystemRole::Manager);
        $deletedTenant->delete();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $selection = session(TenantSelector::SESSION_KEY);

        $responses = [];

        foreach ([$foreign->id, $suspendedMembership->id, $suspendedTenant->id, $deletedTenant->id, 999999] as $tenantId) {
            $responses[] = $this->actingAs($user)
                ->postJson(route('core.tenants.switch', ['tenant' => $tenantId]))
                ->assertNotFound()
                ->getContent();
        }

        $this->assertCount(1, array_unique($responses));
        $this->assertStringNotContainsString('Foreign Store', (string) $responses[0]);
        $this->assertSame($selection, session(TenantSelector::SESSION_KEY));
        $this->actingAs($user)->getJson(route('core.tenant-settings.show'))->assertJsonPath('tenant.name', 'Alpha Store');
        $this->actingAs($user)
            ->get(route('core.tenants.index'))
            ->assertInertia(fn (Assert $page): Assert => $page->where('tenants', [
                ['id' => $this->tenantA->id, 'name' => 'Alpha Store', 'current' => true, 'last_used' => true],
            ]));
    }

    public function test_the_client_cannot_choose_the_tenant_of_a_request(): void
    {
        $owner = $this->memberWithRole($this->tenantA, SystemRole::Owner);
        $this->joinTenant($this->tenantB, $owner, SystemRole::Manager);
        $key = $this->actAsTenant($this->tenantA);

        $this->actingAs($owner)
            ->withHeader(TenantSelector::HEADER, $key)
            ->patchJson(route('core.tenant-settings.update').'?tenant_id='.$this->tenantB->id, ['name' => 'Renamed', 'tenant_id' => $this->tenantB->id])
            ->assertOk()
            ->assertJsonPath('tenant.id', $this->tenantA->id);

        $this->assertSame('Renamed', $this->tenantA->fresh()?->name);
        $this->assertSame('Beta Store', $this->tenantB->fresh()?->name);
    }

    public function test_a_removed_membership_moves_the_next_request_out_of_the_tenant(): void
    {
        $user = $this->memberWithRole($this->tenantA, SystemRole::Manager);
        $this->joinTenant($this->tenantB, $user, SystemRole::Manager);
        $tenantC = Tenant::create(['name' => 'Gamma Store']);
        $this->joinTenant($tenantC, $user, SystemRole::Manager);
        $this->actAsTenant($this->tenantA);

        $this->actingAs($user)->getJson(route('core.tenant-settings.show'))->assertJsonPath('tenant.name', 'Alpha Store');

        TenantUser::query()->where('tenant_id', $this->tenantA->id)->where('user_id', $user->id)->delete();

        $this->actingAs($user)
            ->getJson(route('core.tenant-settings.show'))
            ->assertConflict()
            ->assertExactJson(['message' => __('core::tenancy.selection_lost')]);
        $this->assertNull(session(TenantSelector::SESSION_KEY));

        $this->actingAs($user)
            ->get(route('core.members.index'))
            ->assertRedirect(route('core.tenants.index'));
        $this->actingAs($user)
            ->get(route('core.tenants.index'))
            ->assertInertia(fn (Assert $page): Assert => $page->where('tenants.0.name', 'Beta Store')->where('tenants.1.name', 'Gamma Store')->has('tenants', 2));
    }

    public function test_when_one_tenant_remains_it_is_selected_automatically(): void
    {
        Event::fake([TenantSwitched::class]);
        $user = $this->memberWithRole($this->tenantA, SystemRole::Manager);
        $this->joinTenant($this->tenantB, $user, SystemRole::Accountant);
        $staleKey = $this->actAsTenant($this->tenantA);

        TenantUser::query()->where('tenant_id', $this->tenantA->id)->where('user_id', $user->id)
            ->update(['status' => TenantMembershipStatus::Suspended->value]);

        $this->actingAs($user)
            ->getJson(route('core.tenant-settings.show'))
            ->assertOk()
            ->assertJsonPath('tenant.name', 'Beta Store');

        Event::assertDispatched(TenantSwitched::class, fn (TenantSwitched $event): bool => $event->tenantId === $this->tenantB->id
            && $event->automatic
            && $event->previousTenantId === $this->tenantA->id);

        $this->actingAs($user)
            ->withHeader(TenantSelector::HEADER, $staleKey)
            ->patchJson(route('core.tenant-settings.update'), ['name' => 'Written into the wrong tenant'])
            ->assertConflict();
        $this->assertSame('Beta Store', $this->tenantB->fresh()?->name);
        $this->assertSame('Alpha Store', $this->tenantA->fresh()?->name);
    }

    public function test_a_suspended_tenant_is_left_on_the_next_request(): void
    {
        $user = $this->memberWithRole($this->tenantA, SystemRole::Manager);
        $this->joinTenant($this->tenantB, $user, SystemRole::Manager);
        $this->actAsTenant($this->tenantA);

        $this->tenantA->forceFill(['status' => TenantStatus::Suspended])->save();

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->where('tenancy.current.name', 'Beta Store'));
    }

    public function test_a_tab_with_a_stale_selection_cannot_write_into_the_new_tenant(): void
    {
        $owner = $this->memberWithRole($this->tenantA, SystemRole::Owner);
        $this->joinTenant($this->tenantB, $owner, SystemRole::Owner);

        $this->actingAs($owner)->post(route('core.tenants.switch', ['tenant' => $this->tenantA->id]));
        $firstTab = session(TenantSelector::SESSION_KEY)['key'] ?? '';

        $this->actingAs($owner)->post(route('core.tenants.switch', ['tenant' => $this->tenantB->id]));
        $secondTab = session(TenantSelector::SESSION_KEY)['key'] ?? '';

        $this->flushHeaders()->actingAs($owner)
            ->withHeader(TenantSelector::HEADER, $firstTab)
            ->patchJson(route('core.tenant-settings.update'), ['name' => 'Meant for Alpha'])
            ->assertConflict()
            ->assertExactJson(['message' => __('core::tenancy.switched_elsewhere')]);

        $this->flushHeaders()->actingAs($owner)
            ->withHeaders($this->inertiaHeaders([TenantSelector::HEADER => $firstTab, 'Referer' => url('/app/settings/tenant')]))
            ->patch(route('core.tenant-settings.update'), ['name' => 'Meant for Alpha'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', url('/app/settings/tenant'));

        $this->flushHeaders()->actingAs($owner)
            ->withHeaders($this->inertiaHeaders([TenantSelector::HEADER => $firstTab, 'Referer' => 'https://evil.example/phish']))
            ->patch(route('core.tenant-settings.update'), ['name' => 'Meant for Alpha'])
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('dashboard'));

        $this->flushHeaders()->actingAs($owner)
            ->withHeaders($this->inertiaHeaders())
            ->patch(route('core.tenant-settings.update'), ['name' => 'No selection header'])
            ->assertStatus(409);

        $this->flushHeaders()->actingAs($owner)
            ->withHeaders($this->inertiaHeaders([TenantSelector::HEADER => $firstTab, 'X-Inertia-Partial-Component' => 'Dashboard', 'X-Inertia-Partial-Data' => 'auth']))
            ->get(route('dashboard'))
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', route('dashboard'));

        $this->assertSame('Alpha Store', $this->tenantA->fresh()?->name);
        $this->assertSame('Beta Store', $this->tenantB->fresh()?->name);

        $this->flushHeaders()->actingAs($owner)
            ->withHeaders($this->inertiaHeaders([TenantSelector::HEADER => $firstTab]))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertJsonPath('props.tenancy.selection', $secondTab)
            ->assertJsonPath('props.tenancy.current.name', 'Beta Store');

        $this->flushHeaders()->actingAs($owner)
            ->withHeader(TenantSelector::HEADER, $secondTab)
            ->patchJson(route('core.tenant-settings.update'), ['name' => 'Beta Renamed'])
            ->assertOk();
        $this->assertSame('Beta Renamed', $this->tenantB->fresh()?->name);
        $this->assertSame('Alpha Store', $this->tenantA->fresh()?->name);
    }

    public function test_a_queued_job_keeps_the_tenant_it_was_dispatched_in(): void
    {
        config(['queue.default' => 'database']);
        Route::middleware(['web', 'auth', 'tenant'])->post('/_test/tenancy/dispatch', static function (): array {
            SelectedTenantRecordingJob::dispatch();

            return ['queued' => true];
        });

        $user = $this->memberWithRole($this->tenantA, SystemRole::Manager);
        $this->joinTenant($this->tenantB, $user, SystemRole::Manager);
        $this->actAsTenant($this->tenantA);

        $this->actingAs($user)->postJson('/_test/tenancy/dispatch')->assertOk();
        $this->actingAs($user)->postJson(route('core.tenants.switch', ['tenant' => $this->tenantB->id]))->assertOk();
        $this->actingAs($user)->postJson('/_test/tenancy/dispatch')->assertOk();

        $this->app->make(ManagesTenantContext::class)->set($this->tenantB->id);
        Artisan::call('queue:work', ['--once' => true, '--quiet' => true]);
        Artisan::call('queue:work', ['--once' => true, '--quiet' => true]);

        $this->assertSame([(string) $this->tenantA->id, (string) $this->tenantB->id], SelectedTenantRecordingJob::$tenantIds);
    }

    public function test_guests_share_no_tenant(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page->where('tenancy', ['current' => null, 'selection' => null, 'tenants' => []]));
        $this->post(route('core.tenants.switch', ['tenant' => $this->tenantA->id]))->assertRedirect(route('login'));
    }

    private function inertiaVersion(): string
    {
        $page = $this->flushHeaders()->get(route('home'))->viewData('page');
        $version = is_array($page) ? ($page['version'] ?? null) : null;

        return is_string($version) ? $version : '';
    }

    /**
     * @param  array<string, string>  $extra
     * @return array<string, string>
     */
    private function inertiaHeaders(array $extra = []): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Version' => $this->inertiaVersion(),
            ...$extra,
        ];
    }
}
