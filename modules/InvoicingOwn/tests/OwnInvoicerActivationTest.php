<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\InvoicingOwn\Activation\ActivationRefused;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class OwnInvoicerActivationTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useProfiles();
    }

    public function test_every_route_is_not_found_while_the_flag_is_off(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->getJson(route('invoicing.own.show'))->assertNotFound();
        $this->actingAs($owner)->postJson(route('invoicing.own.activate'), [
            'password' => 'password',
            'declarations' => $this->allDeclarations(),
        ])->assertNotFound();
        $this->actingAs($owner)->postJson(route('invoicing.own.deactivate'), ['password' => 'password'])->assertNotFound();
        $this->assertSame(0, DB::table('invoicing_own_settings')->count());
    }

    public function test_only_the_owner_can_see_and_change_the_activation(): void
    {
        $this->enableFeature('invoicing-own.provider');

        foreach ([SystemRole::Manager, SystemRole::Accountant, SystemRole::Cashier] as $role) {
            [$tenantId, $member] = $this->tenantWithMember($role);
            $this->actAsTenant($tenantId);

            $this->actingAs($member)->getJson(route('invoicing.own.show'))->assertForbidden();
            $this->actingAs($member)->postJson(route('invoicing.own.activate'), [
                'password' => 'password',
                'declarations' => $this->allDeclarations(),
            ])->assertForbidden();
            $this->actingAs($member)->postJson(route('invoicing.own.deactivate'), ['password' => 'password'])->assertForbidden();
        }

        $this->assertSame(0, DB::table('invoicing_own_settings')->count());
    }

    public function test_the_owner_sees_the_profile_disclosure_and_the_required_declarations(): void
    {
        $this->enableFeature('invoicing-own.provider');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->getJson(route('invoicing.own.show'))
            ->assertOk()
            ->assertJsonPath('active', false)
            ->assertJsonPath('issuance_enabled', false)
            ->assertJsonPath('profile.country_code', 'HU')
            ->assertJsonPath('profile.performs.0', 'stub.disclosure.issues')
            ->assertJsonPath('declarations', $this->allDeclarations());

        $this->actingAs($owner)->get(route('invoicing.own.show'))
            ->assertInertia(fn (Assert $page) => $page->component('invoicing/own/Settings')->where('active', false));
    }

    public function test_activation_needs_the_password_and_every_declaration(): void
    {
        $this->enableFeature('invoicing-own.provider');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->postJson(route('invoicing.own.activate'), [
            'password' => 'wrong-password',
            'declarations' => $this->allDeclarations(),
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->actingAs($owner)->postJson(route('invoicing.own.activate'), [
            'password' => 'password',
            'declarations' => array_slice($this->allDeclarations(), 1),
        ])->assertUnprocessable()->assertJsonValidationErrors('declarations');

        $this->actingAs($owner)->postJson(route('invoicing.own.activate'), [
            'password' => 'password',
            'declarations' => [...$this->allDeclarations(), 'something_else'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['declarations', 'declarations.4']);

        $this->assertSame(0, DB::table('invoicing_own_settings')->count());
    }

    public function test_activation_is_refused_without_a_country_profile_for_the_company_country(): void
    {
        $this->enableFeature('invoicing-own.provider');
        $this->useProfiles([]);
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->postJson(route('invoicing.own.activate'), [
            'password' => 'password',
            'declarations' => $this->allDeclarations(),
        ])->assertUnprocessable()->assertJsonValidationErrors('declarations');

        $this->assertSame(0, DB::table('invoicing_own_settings')->count());
    }

    public function test_activation_is_stored_audited_and_isolated_per_tenant(): void
    {
        $this->enableFeature('invoicing-own.provider');
        [$tenantA, $ownerA] = $this->tenantWithMember();
        [$tenantB, $ownerB] = $this->tenantWithMember();

        $this->actAsTenant($tenantA);
        $this->actingAs($ownerA)->postJson(route('invoicing.own.activate'), [
            'password' => 'password',
            'declarations' => $this->allDeclarations(),
        ])->assertOk()->assertJsonPath('active', true);

        $row = DB::table('invoicing_own_settings')->where('tenant_id', $tenantA)->first();
        $this->assertNotNull($row);
        $this->assertSame('HU', $row->profile_country_code);
        $this->assertSame($ownerA->id, (int) $row->activated_by);
        $this->assertSame($this->allDeclarations(), json_decode((string) $row->declarations, true, 8, JSON_THROW_ON_ERROR));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-own.activated')->where('tenant_id', $tenantA)->count());
        $this->assertStringNotContainsString('password', (string) DB::table('core_audit_logs')->where('action', 'invoicing-own.activated')->value('context'));

        $this->actAsTenant($tenantB);
        $this->actingAs($ownerB)->getJson(route('invoicing.own.show'))->assertOk()->assertJsonPath('active', false);
        $this->assertSame(0, DB::table('invoicing_own_settings')->where('tenant_id', $tenantB)->count());
    }

    public function test_deactivation_needs_the_password_and_is_audited(): void
    {
        $this->enableFeature('invoicing-own.provider');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->actingAs($owner)->postJson(route('invoicing.own.activate'), [
            'password' => 'password',
            'declarations' => $this->allDeclarations(),
        ])->assertOk();

        $this->actingAs($owner)->postJson(route('invoicing.own.deactivate'), ['password' => 'nope'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->actingAs($owner)->getJson(route('invoicing.own.show'))->assertJsonPath('active', true);

        $this->actingAs($owner)->postJson(route('invoicing.own.deactivate'), ['password' => 'password'])
            ->assertOk()->assertJsonPath('active', false);

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-own.deactivated')->count());
        $this->assertNotNull(DB::table('invoicing_own_settings')->where('tenant_id', $tenantId)->value('deactivated_at'));
    }

    public function test_the_service_itself_refuses_an_actor_who_is_not_the_owner_or_whose_password_is_wrong(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        [, $manager] = $this->tenantWithMember(SystemRole::Manager);
        DB::table('core_tenant_user')->where('user_id', $manager->id)->update(['tenant_id' => $tenantId]);
        DB::table('core_model_has_roles')->where('model_id', $manager->id)->update(['tenant_id' => $tenantId]);
        $this->actAsTenant($tenantId);
        $service = $this->app->make(OwnInvoicerActivation::class);

        foreach ([[$manager, 'password', 'not_authorized'], [$owner, 'wrong-password', 'password_invalid'], [$owner, '', 'password_invalid']] as [$actor, $password, $reason]) {
            try {
                $service->activate($actor, $password, $this->allDeclarations(), null, null);
                $this->fail('The activation must be refused.');
            } catch (ActivationRefused $refused) {
                $this->assertSame($reason, $refused->reason);
            }
        }

        $service->activate($owner, 'password', $this->allDeclarations(), null, null);

        foreach ([[$manager, 'password', 'not_authorized'], [$owner, 'wrong-password', 'password_invalid']] as [$actor, $password, $reason]) {
            try {
                $service->deactivate($actor, $password, null, null);
                $this->fail('The deactivation must be refused.');
            } catch (ActivationRefused $refused) {
                $this->assertSame($reason, $refused->reason);
            }
        }

        $this->assertTrue($service->isActive());
        $this->assertSame(1, DB::table('invoicing_own_activation_evidence')->count());
    }

    public function test_in_production_a_draft_declarations_version_cannot_be_activated(): void
    {
        $this->enableFeature('invoicing-own.provider');
        config(['app.env' => 'production']);
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->getJson(route('invoicing.own.show'))->assertJsonPath('declarations_approved', false);
        $this->actingAs($owner)->postJson(route('invoicing.own.activate'), [
            'password' => 'password',
            'declarations' => $this->allDeclarations(),
        ])->assertUnprocessable()->assertJsonValidationErrors('declarations');

        config(['invoicing-own.approved_declarations_versions' => ['2026-12-14-draft']]);
        $this->actingAs($owner)->postJson(route('invoicing.own.activate'), [
            'password' => 'password',
            'declarations' => $this->allDeclarations(),
        ])->assertUnprocessable();

        $this->assertSame(0, DB::table('invoicing_own_settings')->count());
        $this->assertSame(0, DB::table('invoicing_own_activation_evidence')->count());

        config(['invoicing-own.declarations_version' => '2027-01-10', 'invoicing-own.approved_declarations_versions' => ['2027-01-10']]);
        $this->actingAs($owner)->postJson(route('invoicing.own.activate'), [
            'password' => 'password',
            'declarations' => $this->allDeclarations(),
        ])->assertOk()->assertJsonPath('active', true);
    }

    public function test_the_legal_evidence_row_is_written_for_every_activation_and_deactivation(): void
    {
        $this->enableFeature('invoicing-own.provider');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)->postJson(route('invoicing.own.activate'), ['password' => 'password', 'declarations' => $this->allDeclarations()])->assertOk();
        $this->actingAs($owner)->postJson(route('invoicing.own.deactivate'), ['password' => 'password'])->assertOk();

        $rows = DB::table('invoicing_own_activation_evidence')->where('tenant_id', $tenantId)->orderBy('id')->get();
        $this->assertSame(['activated', 'deactivated'], $rows->pluck('event')->all());
        $this->assertSame([$owner->id, $owner->id], $rows->pluck('actor_user_id')->map(static fn ($id): int => (int) $id)->all());
        $this->assertSame('2026-12-14-draft', $rows[0]->declarations_version);
        $this->assertSame($this->allDeclarations(), json_decode((string) $rows[0]->declarations, true, 8, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('password', json_encode($rows->all(), JSON_THROW_ON_ERROR));
    }

    public function test_the_management_routes_are_rate_limited(): void
    {
        $this->enableFeature('invoicing-own.provider');
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->actingAs($owner)->postJson(route('invoicing.own.deactivate'), ['password' => 'wrong'])->assertUnprocessable();
        }

        $this->actingAs($owner)->postJson(route('invoicing.own.deactivate'), ['password' => 'wrong'])->assertTooManyRequests();
    }
}
