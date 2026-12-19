<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Proposals;

use App\Models\User;
use FountainTrade\Ai\Proposals\ProposalService;
use FountainTrade\Ai\Tests\Support\InteractsWithAiTenants;
use FountainTrade\Ai\Tools\Principal;
use FountainTrade\Ai\Tools\ToolRisk;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ActionProposalPageTest extends TestCase
{
    use InteractsWithAiTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('ai.tools');
        $this->enableFeature('ai.actions');
    }

    /**
     * @return array{0: int, 1: User, 2: int, 3: int}
     */
    private function scenario(SystemRole $role = SystemRole::Manager): array
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $productId = $this->product($tenantId, 'PAGE-'.bin2hex(random_bytes(3)));
        $this->stock($tenantId, $productId, '10.000');

        return [$tenantId, $user, $this->locationOf($tenantId), $productId];
    }

    private function propose(int $tenantId, User $user, int $locationId, int $productId, string $quantity = '-3'): int
    {
        return $this->app->make(ProposalService::class)->propose(
            new Principal($user->id, $tenantId, [ToolRisk::Read, ToolRisk::Write]),
            'stock_adjustment',
            ['location_id' => $locationId, 'product_id' => $productId, 'quantity' => $quantity],
        )->id;
    }

    public function test_the_page_lists_the_pending_proposals_of_the_user_with_a_server_side_preview(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        $colleague = $this->addMember($tenantId, SystemRole::Manager);
        $mine = $this->propose($tenantId, $user, $locationId, $productId);
        $this->propose($tenantId, $colleague, $locationId, $productId, '-1');
        $this->actAsTenant($tenantId);

        $this->actingAs($user)
            ->get(route('ai.actions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ai/Actions')
                ->has('pending', 1)
                ->where('pending.0.id', $mine)
                ->where('pending.0.action', 'stock_adjustment')
                ->where('pending.0.preview.current_quantity', '10.000')
                ->where('pending.0.preview.change', '-3.000')
                ->where('pending.0.preview.resulting_quantity', '7.000')
                ->has('recent', 0));
    }

    public function test_approving_from_the_page_applies_the_change_once(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        $proposal = $this->propose($tenantId, $user, $locationId, $productId);
        $this->actAsTenant($tenantId);

        $this->actingAs($user)->post(route('ai.actions.approve', $proposal))->assertRedirect(route('ai.actions.index'))->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('ai.actions.approve', $proposal))->assertSessionHasErrors('proposal');

        $this->assertSame('7.000', (string) DB::table('inventory_stock_levels')->where('tenant_id', $tenantId)->where('product_id', $productId)->value('quantity'));
        $this->assertSame(1, DB::table('inventory_stock_movements')->where('tenant_id', $tenantId)->count());
    }

    public function test_rejecting_from_the_page_changes_nothing(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        $proposal = $this->propose($tenantId, $user, $locationId, $productId);
        $this->actAsTenant($tenantId);

        $this->actingAs($user)->post(route('ai.actions.reject', $proposal))->assertRedirect(route('ai.actions.index'));

        $this->assertSame('rejected', DB::table('ai_action_proposals')->where('id', $proposal)->value('status'));
        $this->assertSame('10.000', (string) DB::table('inventory_stock_levels')->where('tenant_id', $tenantId)->where('product_id', $productId)->value('quantity'));
    }

    public function test_the_proposal_of_a_colleague_or_another_tenant_cannot_be_decided_from_the_page(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        $colleague = $this->addMember($tenantId, SystemRole::Manager);
        [$otherTenant, $otherUser, $otherLocation, $otherProduct] = $this->scenario();
        $colleaguesProposal = $this->propose($tenantId, $colleague, $locationId, $productId, '-1');
        $foreignProposal = $this->propose($otherTenant, $otherUser, $otherLocation, $otherProduct, '-1');
        $this->actAsTenant($tenantId);

        $this->actingAs($user)->post(route('ai.actions.approve', $colleaguesProposal))->assertSessionHasErrors('proposal');
        $this->actingAs($user)->post(route('ai.actions.approve', $foreignProposal))->assertSessionHasErrors('proposal');
        $this->actingAs($user)->post(route('ai.actions.reject', $foreignProposal))->assertSessionHasErrors('proposal');

        $this->assertSame(0, DB::table('inventory_stock_movements')->count());
        $this->assertSame(['pending', 'pending'], DB::table('ai_action_proposals')->orderBy('id')->pluck('status')->all());
    }

    public function test_a_user_without_the_approval_permission_gets_403(): void
    {
        [$tenantId, $accountant] = $this->scenario(SystemRole::Accountant);
        $this->actAsTenant($tenantId);

        $this->actingAs($accountant)->get(route('ai.actions.index'))->assertForbidden();
        $this->actingAs($accountant)->post(route('ai.actions.approve', 1))->assertForbidden();
        $this->actingAs($accountant)->post(route('ai.actions.reject', 1))->assertForbidden();
    }

    public function test_the_page_is_closed_by_the_flag(): void
    {
        [$tenantId, $user] = $this->scenario();
        $this->actAsTenant($tenantId);
        $this->disableFeature('ai.actions');

        $this->actingAs($user)->get(route('ai.actions.index'))->assertNotFound();
        $this->actingAs($user)->post(route('ai.actions.approve', 1))->assertNotFound();
    }

    public function test_a_guest_is_sent_to_the_login(): void
    {
        $this->get('/app/ai/actions')->assertRedirect();
        $this->post('/app/ai/actions/1/approve')->assertRedirect();
    }
}
