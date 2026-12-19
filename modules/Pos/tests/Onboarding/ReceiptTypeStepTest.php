<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Tests\Onboarding;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Tests\Concerns\InteractsWithAuditLog;
use FountainTrade\Pos\Settings\PosSettings;
use FountainTrade\Pos\Tests\Concerns\InteractsWithPosTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ReceiptTypeStepTest extends TestCase
{
    use InteractsWithAuditLog;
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
        $step = collect($response->json('steps'))->firstWhere('key', 'receipt');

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
        $this->assertSame(
            [PosSettings::USE_RECEIPT_NAME => true],
            $this->auditContext($this->auditRow('pos.settings.updated'))['changed'],
        );

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'receipt']), ['document_kind' => 'slip'])
            ->assertOk();

        $this->assertFalse($this->app->make(PosSettings::class)->enabled(PosSettings::USE_RECEIPT_NAME));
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
        $this->assertNoAuditRow('pos.settings.updated');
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

        $step = collect($this->actingAs($otherOwner)->getJson(route('core.onboarding.index'))->assertOk()->json('steps'))->firstWhere('key', 'receipt');

        $this->assertSame('pending', $step['status']);
        $this->assertSame('slip', $step['current']['document_kind']);
        $this->assertFalse($this->app->make(PosSettings::class)->enabled(PosSettings::USE_RECEIPT_NAME));
    }
}
