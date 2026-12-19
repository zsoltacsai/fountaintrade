<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Stock;

use App\Models\User;
use FountainTrade\Ai\Llm\FakeModelProvider;
use FountainTrade\Ai\Llm\ModelFinish;
use FountainTrade\Ai\Llm\ModelResponse;
use FountainTrade\Ai\Llm\ProviderRegistry;
use FountainTrade\Ai\Tests\Support\InteractsWithAiTenants;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class StockAdvicePageTest extends TestCase
{
    use InteractsWithAiTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('ai.tools');
        $this->enableFeature('ai.actions');
        $this->enableFeature('ai.stock-advice');
    }

    /**
     * @return array{0: int, 1: User, 2: int, 3: int}
     */
    private function scenario(string $quantity = '-4.000', SystemRole $role = SystemRole::Manager): array
    {
        [$tenantId, $user] = $this->tenantWithMember($role);
        $productId = $this->product($tenantId, 'ADV-'.bin2hex(random_bytes(3)));
        $this->stock($tenantId, $productId, $quantity);
        $this->actAsTenant($tenantId);

        return [$tenantId, $user, $this->locationOf($tenantId), $productId];
    }

    private function say(string $text): void
    {
        $fake = new FakeModelProvider('fake', [new ModelResponse($text, finish: ModelFinish::Stop)]);
        $this->app->make(ProviderRegistry::class)->extend('fake', static fn (): FakeModelProvider => $fake);
    }

    public function test_the_page_lists_the_findings_with_names_and_offers_a_correction_only_for_negative_stock(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        $this->stock($tenantId, $this->product($tenantId, 'OLD'), '12.000');

        $this->actingAs($user)
            ->get(route('ai.stock.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ai/Stock')
                ->where('total', 2)
                ->where('findings.0.kind', 'negative_stock')
                ->where('findings.0.severity', 'critical')
                ->where('findings.0.product_id', $productId)
                ->where('findings.0.location_id', $locationId)
                ->where('findings.0.location_name', 'Main')
                ->where('findings.0.metrics.quantity', '-4.000')
                ->where('findings.0.can_correct', true)
                ->where('findings.0.explanation', null)
                ->where('findings.1.kind', 'dead_stock')
                ->where('findings.1.can_correct', false)
                ->where('explained', false)
                ->where('note', null));
    }

    public function test_the_page_never_shows_the_findings_of_another_tenant(): void
    {
        [$tenantId, $user] = $this->scenario('5.000');
        [$otherTenant] = $this->tenantWithMember();
        $foreign = $this->product($otherTenant, 'FOREIGN');
        $this->stock($otherTenant, $foreign, '-9.000');
        $this->actAsTenant($tenantId);

        $this->actingAs($user)
            ->get(route('ai.stock.index'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('total', 1)
                ->where('findings.0.kind', 'dead_stock')
                ->missing('findings.1'));
    }

    public function test_asking_for_explanations_calls_the_model_once_and_shows_the_text_on_the_next_load(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        $key = 'negative_stock:'.$locationId.':'.$productId;
        $this->say((string) json_encode(['explanations' => [['key' => $key, 'text' => 'Check the last delivery note.']]]));

        $this->actingAs($user)
            ->followingRedirects()
            ->post(route('ai.stock.explain'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->component('ai/Stock')
                ->where('explained', true)
                ->where('findings.0.explanation', 'Check the last delivery note.')
                ->where('note', null));

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'ai.stock_advice.generated')->where('tenant_id', $tenantId)->where('origin', 'ai')->count());
    }

    public function test_a_failing_or_unavailable_model_leaves_the_findings_with_a_note(): void
    {
        [, $user] = $this->scenario();
        $this->say('not json');

        $this->actingAs($user)
            ->followingRedirects()
            ->post(route('ai.stock.explain'))
            ->assertInertia(fn (Assert $page): Assert => $page
                ->where('total', 1)
                ->where('findings.0.explanation', null)
                ->whereNot('note', null));
    }

    public function test_a_correction_creates_a_pending_proposal_to_zero_and_changes_no_stock_until_it_is_approved(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();

        $this->actingAs($user)
            ->post(route('ai.stock.correct'), ['location_id' => $locationId, 'product_id' => $productId])
            ->assertRedirect(route('ai.actions.index'))
            ->assertSessionHasNoErrors();

        $proposal = DB::table('ai_action_proposals')->where('tenant_id', $tenantId)->first();
        $this->assertNotNull($proposal);
        $this->assertSame('pending', $proposal->status);
        $this->assertSame($user->id, (int) $proposal->user_id);
        $this->assertSame('-4.000', (string) DB::table('inventory_stock_levels')->where('tenant_id', $tenantId)->value('quantity'));
        $this->assertSame(0, DB::table('inventory_stock_movements')->where('tenant_id', $tenantId)->count());

        $this->actingAs($user)->get(route('ai.actions.index'))->assertInertia(fn (Assert $page): Assert => $page
            ->where('pending.0.preview.change', '4.000')
            ->where('pending.0.preview.resulting_quantity', '0.000'));

        $this->actingAs($user)->post(route('ai.actions.approve', $proposal->id))->assertSessionHasNoErrors();

        $this->assertSame('0.000', (string) DB::table('inventory_stock_levels')->where('tenant_id', $tenantId)->value('quantity'));
    }

    public function test_a_correction_is_refused_when_the_stock_is_not_negative_or_belongs_to_another_tenant(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario('3.000');
        [$otherTenant] = $this->tenantWithMember();
        $foreign = $this->product($otherTenant, 'FOREIGN');
        $this->stock($otherTenant, $foreign, '-2.000');
        $this->actAsTenant($tenantId);

        $this->actingAs($user)->post(route('ai.stock.correct'), ['location_id' => $locationId, 'product_id' => $productId])->assertSessionHasErrors('proposal');
        $this->actingAs($user)->post(route('ai.stock.correct'), ['location_id' => $this->locationOf($otherTenant), 'product_id' => $foreign])->assertSessionHasErrors('proposal');
        $this->actingAs($user)->post(route('ai.stock.correct'), ['location_id' => 0, 'product_id' => 'x'])->assertSessionHasErrors(['location_id', 'product_id']);

        $this->assertSame(0, DB::table('ai_action_proposals')->count());
    }

    public function test_the_correction_needs_the_proposal_flag_and_the_page_hides_the_button_without_it(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        $this->disableFeature('ai.actions');

        $this->actingAs($user)->post(route('ai.stock.correct'), ['location_id' => $locationId, 'product_id' => $productId])->assertSessionHasErrors('proposal');
        $this->actingAs($user)->get(route('ai.stock.index'))->assertInertia(fn (Assert $page): Assert => $page->where('findings.0.can_correct', false));

        $this->assertSame(0, DB::table('ai_action_proposals')->where('tenant_id', $tenantId)->count());
    }

    public function test_the_page_is_closed_by_the_flag_the_package_and_the_permission(): void
    {
        [$tenantId, $user] = $this->scenario();
        [$withoutAiTenant, $withoutAiUser] = $this->tenantWithMember(withAi: false);
        [$accountantTenant, $accountant] = $this->scenario('1.000', SystemRole::Accountant);

        $this->actAsTenant($accountantTenant);
        $this->actingAs($accountant)->get(route('ai.stock.index'))->assertForbidden();
        $this->actingAs($accountant)->post(route('ai.stock.explain'))->assertForbidden();
        $this->actingAs($accountant)->post(route('ai.stock.correct'), ['location_id' => 1, 'product_id' => 1])->assertForbidden();

        $this->actAsTenant($withoutAiTenant);
        $this->actingAs($withoutAiUser)->get(route('ai.stock.index'))->assertStatus(403);

        $this->actAsTenant($tenantId);
        $this->disableFeature('ai.stock-advice');
        $this->actingAs($user)->get(route('ai.stock.index'))->assertNotFound();
        $this->actingAs($user)->post(route('ai.stock.explain'))->assertNotFound();
        $this->actingAs($user)->post(route('ai.stock.correct'), ['location_id' => 1, 'product_id' => 1])->assertNotFound();
    }

    public function test_a_guest_is_sent_to_the_login(): void
    {
        $this->get('/app/ai/stock')->assertRedirect();
        $this->post('/app/ai/stock/explain')->assertRedirect();
        $this->post('/app/ai/stock/corrections')->assertRedirect();
    }
}
