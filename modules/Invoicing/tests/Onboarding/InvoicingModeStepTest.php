<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Onboarding;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class InvoicingModeStepTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('core.onboarding');
    }

    /**
     * @return array{0: int, 1: User}
     */
    protected function entitledTenant(SystemRole $role = SystemRole::Owner): array
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $this->app->make(Entitlements::class)->assignPlanForTenant($tenantId, 'premium', actor: 'test');

        return [$tenantId, $user];
    }

    public function test_the_step_is_offered_with_the_no_invoicing_choice_only_while_no_provider_is_chosen(): void
    {
        [$tenantId, $owner] = $this->entitledTenant();
        $this->actAsTenant($tenantId);

        $step = $this->step($owner);

        $this->assertNotNull($step);
        $this->assertSame('pending', $step['status']);
        $this->assertSame(['active_provider' => null], $step['current']);
        $this->assertSame([['value' => 'none', 'url' => null]], $step['options']['modes']);
        $this->assertSame(route('invoicing.index'), $step['settings_url']);
    }

    public function test_the_own_invoicer_is_offered_with_its_settings_page_when_the_feature_is_on(): void
    {
        [$tenantId, $owner] = $this->entitledTenant();
        $this->actAsTenant($tenantId);
        $this->enableFeature('invoicing-own.provider');

        $step = $this->step($owner);

        $this->assertNotNull($step);
        $this->assertContains(['value' => 'own', 'url' => route('invoicing.own.show')], $step['options']['modes']);
    }

    public function test_choosing_a_mode_completes_the_step_without_storing_any_invoicing_setting(): void
    {
        [$tenantId, $owner] = $this->entitledTenant();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'invoicing']), ['mode' => 'none'])
            ->assertOk()
            ->assertJsonPath('step.status', 'completed');

        $this->assertSame(0, DB::table('invoicing_provider_settings')->count());
        $this->assertSame('completed', $this->step($owner)['status'] ?? null);
    }

    public function test_a_mode_that_is_not_offered_is_rejected(): void
    {
        [$tenantId, $owner] = $this->entitledTenant();
        $this->actAsTenant($tenantId);

        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'invoicing']), ['mode' => 'own'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('mode');
        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'invoicing']), ['mode' => 'unknown'])
            ->assertUnprocessable();
        $this->assertSame('pending', $this->step($owner)['status'] ?? null);
    }

    public function test_a_member_who_cannot_manage_the_wizard_cannot_apply_the_step(): void
    {
        [$tenantId, $accountant] = $this->entitledTenant(SystemRole::Accountant);
        $this->actAsTenant($tenantId);

        $this->actingAs($accountant)
            ->postJson(route('core.onboarding.apply', ['step' => 'invoicing']), ['mode' => 'none'])
            ->assertForbidden();
    }

    public function test_the_progress_of_one_workspace_is_not_visible_in_another(): void
    {
        [$tenantId, $owner] = $this->entitledTenant();
        $this->actAsTenant($tenantId);
        $this->actingAs($owner)
            ->postJson(route('core.onboarding.apply', ['step' => 'invoicing']), ['mode' => 'none'])
            ->assertOk();

        [$otherId, $otherOwner] = $this->entitledTenant();
        $this->actAsTenant($otherId);

        $this->assertSame('pending', $this->step($otherOwner)['status'] ?? null);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function step(User $user): ?array
    {
        $steps = $this->actingAs($user)->getJson(route('core.onboarding.index'))->assertOk()->json('steps');

        foreach ((array) $steps as $step) {
            if (is_array($step) && ($step['key'] ?? null) === 'invoicing') {
                return $step;
            }
        }

        return null;
    }
}
