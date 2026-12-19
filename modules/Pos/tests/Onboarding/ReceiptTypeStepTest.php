<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Onboarding;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Pos\Settings\PosSettings;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ReceiptTypeStepTest extends TestCase
{
    use InteractsWithPosTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.onboarding');
    }

    public function test_the_step_is_offered_with_the_current_document_kind_and_a_choice(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $response = $this->actingAs($owner)->getJson(route('core.onboarding.index'))->assertOk();
        $step = $this->stepOf($response->json('steps'));

        $this->assertNotNull($step);
        $this->assertSame('pending', $step['status']);
        $this->assertSame(['document_kind' => 'slip'], $step['current']);
        $this->assertSame(['slip', 'receipt'], $step['options']['document_kinds']);
        $this->assertSame(route('pos.settings.edit'), $step['settings_url']);
    }

    public function test_choosing_the_receipt_name_sets_the_pos_setting_and_leaves_a_settings_audit_entry(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'receipt']), ['document_kind' => 'receipt'])
            ->assertOk()
            ->assertJsonPath('step.status', 'completed')
            ->assertJsonPath('step.current.document_kind', 'receipt');

        $this->assertTrue($this->app->make(PosSettings::class)->enabled(PosSettings::USE_RECEIPT_NAME));
        $audit = DB::table('core_audit_logs')->where('action', 'pos.settings.updated')->where('tenant_id', $tenantId)->first();
        $this->assertNotNull($audit);
        $this->assertSame(
            [PosSettings::USE_RECEIPT_NAME => true],
            json_decode((string) $audit->context, true, 64, JSON_THROW_ON_ERROR)['changed'],
        );

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'receipt']), ['document_kind' => 'slip'])
            ->assertOk();

        $this->assertFalse($this->app->make(PosSettings::class)->enabled(PosSettings::USE_RECEIPT_NAME));
    }

    public function test_confirming_the_current_choice_changes_nothing_and_leaves_a_reviewed_audit_entry(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'receipt']), ['document_kind' => 'slip'])
            ->assertOk()
            ->assertJsonPath('step.status', 'completed');

        $this->assertSame(0, DB::table('pos_settings')->count());
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'pos.settings.updated')->count());
        $audit = DB::table('core_audit_logs')->where('action', 'pos.settings.reviewed')->where('tenant_id', $tenantId)->first();
        $this->assertNotNull($audit);
        $this->assertSame(
            [PosSettings::USE_RECEIPT_NAME => false],
            json_decode((string) $audit->context, true, 64, JSON_THROW_ON_ERROR)['unchanged'],
        );
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'onboarding.step.completed')->where('tenant_id', $tenantId)->count());
    }

    public function test_a_real_change_leaves_no_reviewed_audit_entry(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'receipt']), ['document_kind' => 'receipt'])
            ->assertOk();

        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'pos.settings.reviewed')->count());
    }

    public function test_an_unknown_document_kind_is_rejected_and_changes_nothing(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'receipt']), ['document_kind' => 'invoice'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('document_kind');

        $this->actingAs($owner)->postJson(route('core.onboarding.apply', ['step' => 'receipt']), [])->assertUnprocessable();
        $this->assertSame(0, DB::table('pos_settings')->count());
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'pos.settings.updated')->count());
    }

    public function test_a_member_who_cannot_manage_the_wizard_cannot_apply_the_step(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);

        $this->actingAs($manager)
            ->postJson(route('core.onboarding.apply', ['step' => 'receipt']), ['document_kind' => 'receipt'])
            ->assertForbidden();

        $this->assertFalse($this->app->make(PosSettings::class)->enabled(PosSettings::USE_RECEIPT_NAME));
    }

    public function test_the_choice_of_one_tenant_does_not_reach_another(): void
    {
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'receipt']), ['document_kind' => 'receipt'])
            ->assertOk();

        [$otherId, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherId);

        $step = $this->stepOf($this->actingAs($otherOwner)->getJson(route('core.onboarding.index'))->assertOk()->json('steps'));

        $this->assertNotNull($step);
        $this->assertSame('pending', $step['status']);
        $this->assertSame('slip', $step['current']['document_kind']);
        $this->assertFalse($this->app->make(PosSettings::class)->enabled(PosSettings::USE_RECEIPT_NAME));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function stepOf(mixed $steps): ?array
    {
        foreach ((array) $steps as $step) {
            if (is_array($step) && ($step['key'] ?? null) === 'receipt') {
                return $step;
            }
        }

        return null;
    }
}
