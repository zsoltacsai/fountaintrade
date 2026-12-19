<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Proposals;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Ai\Models\ActionProposal;
use FountainTrade\Ai\Proposals\InvalidProposal;
use FountainTrade\Ai\Proposals\ProposalRefused;
use FountainTrade\Ai\Proposals\ProposalService;
use FountainTrade\Ai\Proposals\ProposalStatus;
use FountainTrade\Ai\Services\AiDataPurger;
use FountainTrade\Ai\Tests\Support\InteractsWithAiTenants;
use FountainTrade\Ai\Tools\Principal;
use FountainTrade\Ai\Tools\ToolRisk;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ProposalServiceTest extends TestCase
{
    use InteractsWithAiTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('ai.tools');
        $this->enableFeature('ai.actions');
    }

    private function service(): ProposalService
    {
        return $this->app->make(ProposalService::class);
    }

    private function principal(User $user, int $tenantId): Principal
    {
        return new Principal($user->id, $tenantId, [ToolRisk::Read, ToolRisk::Write]);
    }

    /**
     * @return array{0: int, 1: User, 2: int, 3: int}
     */
    private function scenario(string $stock = '10.000'): array
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $productId = $this->product($tenantId, 'ADJ-'.bin2hex(random_bytes(3)));
        $this->stock($tenantId, $productId, $stock);

        return [$tenantId, $user, $this->locationOf($tenantId), $productId];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(int $locationId, int $productId, string $quantity = '-3'): array
    {
        return ['location_id' => $locationId, 'product_id' => $productId, 'quantity' => $quantity];
    }

    private function level(int $tenantId, int $productId): string
    {
        return (string) DB::table('inventory_stock_levels')->where('tenant_id', $tenantId)->where('product_id', $productId)->value('quantity');
    }

    private function refusal(callable $callback): string
    {
        try {
            $callback();
        } catch (ProposalRefused $exception) {
            return $exception->reason;
        }

        $this->fail('The proposal was not refused.');
    }

    public function test_proposing_creates_a_pending_proposal_and_changes_no_data(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();

        $proposal = $this->service()->propose($this->principal($user, $tenantId), 'stock_adjustment', $this->payload($locationId, $productId));

        $this->assertSame(ProposalStatus::Pending, $proposal->status);
        $this->assertSame('10.000', $this->level($tenantId, $productId));
        $this->assertSame(0, DB::table('inventory_stock_movements')->where('tenant_id', $tenantId)->count());
        $this->assertTrue($proposal->expires_at->isFuture());
        $audit = DB::table('core_audit_logs')->where('action', 'ai.proposal.created')->where('tenant_id', $tenantId)->first();
        $this->assertNotNull($audit);
        $this->assertSame('ai', $audit->origin);
        $this->assertSame($user->id, (int) $audit->actor_id);
    }

    public function test_the_parameters_are_stored_encrypted(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();

        $proposal = $this->service()->propose($this->principal($user, $tenantId), 'stock_adjustment', $this->payload($locationId, $productId, '-2.5'));
        $raw = (string) DB::table('ai_action_proposals')->where('id', $proposal->id)->value('payload');

        $this->assertStringNotContainsString('quantity', $raw);
        $this->assertStringNotContainsString('-2.500', $raw);
        $decrypted = json_decode(Crypt::decryptString($raw), true);

        $this->assertIsArray($decrypted);
        $this->assertSame('-2.500', $decrypted['quantity']);
    }

    public function test_the_same_proposal_is_not_created_twice(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        $principal = $this->principal($user, $tenantId);

        $first = $this->service()->propose($principal, 'stock_adjustment', $this->payload($locationId, $productId));
        $second = $this->service()->propose($principal, 'stock_adjustment', $this->payload($locationId, $productId, '-3.000'));

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, DB::table('ai_action_proposals')->where('tenant_id', $tenantId)->count());
    }

    public function test_the_user_row_is_locked_before_the_duplicate_and_cap_checks_so_concurrent_proposals_serialise(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        $statements = [];
        DB::listen(static function ($query) use (&$statements): void {
            $statements[] = strtolower($query->sql);
        });

        $this->service()->propose($this->principal($user, $tenantId), 'stock_adjustment', $this->payload($locationId, $productId));

        $lock = $this->firstStatement($statements, static fn (string $sql): bool => str_contains($sql, 'from `users`') && str_contains($sql, 'for update'));
        $duplicate = $this->firstStatement($statements, static fn (string $sql): bool => str_contains($sql, 'from `ai_action_proposals`') && str_contains($sql, '`payload_hash`'));
        $insert = $this->firstStatement($statements, static fn (string $sql): bool => str_contains($sql, 'insert into `ai_action_proposals`'));

        $this->assertNotNull($lock);
        $this->assertNotNull($duplicate);
        $this->assertNotNull($insert);
        $this->assertLessThan($duplicate, $lock);
        $this->assertLessThan($insert, $duplicate);
    }

    public function test_a_repeated_proposal_is_recorded_and_notified_once(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        $principal = $this->principal($user, $tenantId);

        $this->service()->propose($principal, 'stock_adjustment', $this->payload($locationId, $productId));
        $this->service()->propose($principal, 'stock_adjustment', $this->payload($locationId, $productId));

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'ai.proposal.created')->where('tenant_id', $tenantId)->count());
    }

    /**
     * @param  list<string>  $statements
     * @param  callable(string): bool  $matches
     */
    private function firstStatement(array $statements, callable $matches): ?int
    {
        foreach ($statements as $index => $sql) {
            if ($matches($sql)) {
                return $index;
            }
        }

        return null;
    }

    public function test_invalid_parameters_are_refused_by_field(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario('2.000');
        [, , , $foreignProduct] = $this->scenario();
        $principal = $this->principal($user, $tenantId);

        foreach ([
            [$this->payload($locationId + 999, $productId), ['location_id']],
            [$this->payload($locationId, $foreignProduct), ['product_id']],
            [$this->payload($locationId, $productId, '0'), ['quantity']],
            [$this->payload($locationId, $productId, '1e3'), ['quantity']],
            [$this->payload($locationId, $productId, '-2.001'), ['quantity']],
        ] as [$payload, $fields]) {
            try {
                $this->service()->propose($principal, 'stock_adjustment', $payload);
                $this->fail('The parameters were accepted.');
            } catch (InvalidProposal $exception) {
                $this->assertSame($fields, $exception->fields);
            }
        }

        $this->assertSame(0, DB::table('ai_action_proposals')->count());
    }

    public function test_the_pending_proposals_of_a_user_are_capped(): void
    {
        config()->set('ai.proposals.max_pending', 2);
        [$tenantId, $user, $locationId, $productId] = $this->scenario('100.000');
        $principal = $this->principal($user, $tenantId);

        $this->service()->propose($principal, 'stock_adjustment', $this->payload($locationId, $productId, '-1'));
        $this->service()->propose($principal, 'stock_adjustment', $this->payload($locationId, $productId, '-2'));

        $this->assertSame('too_many_pending', $this->refusal(fn () => $this->service()->propose($principal, 'stock_adjustment', $this->payload($locationId, $productId, '-3'))));
    }

    public function test_approving_applies_the_stored_parameters_once_and_audits_the_approver(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        $proposal = $this->service()->propose($this->principal($user, $tenantId), 'stock_adjustment', $this->payload($locationId, $productId));

        $done = $this->service()->approve($tenantId, $proposal->id, $user);

        $this->assertSame(ProposalStatus::Executed, $done->status);
        $this->assertSame('7.000', $this->level($tenantId, $productId));
        $movement = DB::table('inventory_stock_movements')->where('tenant_id', $tenantId)->first();
        $this->assertNotNull($movement);
        $this->assertSame($done->result_id, (int) $movement->id);
        $this->assertSame($user->id, (int) $movement->actor_id);
        $this->assertSame('ai_proposal', $movement->source_type);
        $this->assertSame($proposal->id, (int) $movement->source_id);
        $audit = DB::table('core_audit_logs')->where('action', 'ai.proposal.executed')->where('tenant_id', $tenantId)->first();
        $this->assertNotNull($audit);
        $this->assertSame('ai', $audit->origin);
        $this->assertSame($user->id, (int) $audit->actor_id);
        $this->assertSame('not_pending', $this->refusal(fn () => $this->service()->approve($tenantId, $proposal->id, $user)));
        $this->assertSame('7.000', $this->level($tenantId, $productId));
        $this->assertSame(1, DB::table('inventory_stock_movements')->where('tenant_id', $tenantId)->count());
    }

    public function test_another_user_of_the_same_tenant_cannot_decide_a_proposal(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        $colleague = $this->addMember($tenantId, SystemRole::Owner);
        $proposal = $this->service()->propose($this->principal($user, $tenantId), 'stock_adjustment', $this->payload($locationId, $productId));

        $this->assertSame('not_found', $this->refusal(fn () => $this->service()->approve($tenantId, $proposal->id, $colleague)));
        $this->assertSame('not_found', $this->refusal(fn () => $this->service()->reject($tenantId, $proposal->id, $colleague)));
        $this->assertSame('10.000', $this->level($tenantId, $productId));
        $this->assertSame(ProposalStatus::Pending->value, DB::table('ai_action_proposals')->where('id', $proposal->id)->value('status'));
    }

    public function test_a_proposal_of_another_tenant_cannot_be_decided(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        [$otherTenant, $otherUser] = $this->tenantWithMember();
        $proposal = $this->service()->propose($this->principal($user, $tenantId), 'stock_adjustment', $this->payload($locationId, $productId));

        $this->assertSame('not_found', $this->refusal(fn () => $this->service()->approve($otherTenant, $proposal->id, $otherUser)));
        $this->assertSame('not_found', $this->refusal(fn () => $this->service()->approve($otherTenant, $proposal->id, $user)));
        $this->assertSame('10.000', $this->level($tenantId, $productId));
    }

    public function test_a_rejected_proposal_cannot_be_approved(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        $proposal = $this->service()->propose($this->principal($user, $tenantId), 'stock_adjustment', $this->payload($locationId, $productId));

        $rejected = $this->service()->reject($tenantId, $proposal->id, $user);

        $this->assertSame(ProposalStatus::Rejected, $rejected->status);
        $this->assertSame('not_pending', $this->refusal(fn () => $this->service()->approve($tenantId, $proposal->id, $user)));
        $this->assertSame('not_pending', $this->refusal(fn () => $this->service()->reject($tenantId, $proposal->id, $user)));
        $this->assertSame('10.000', $this->level($tenantId, $productId));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'ai.proposal.rejected')->where('tenant_id', $tenantId)->count());
    }

    public function test_an_expired_proposal_is_not_executed(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        $proposal = $this->service()->propose($this->principal($user, $tenantId), 'stock_adjustment', $this->payload($locationId, $productId));
        DB::table('ai_action_proposals')->where('id', $proposal->id)->update(['expires_at' => CarbonImmutable::now()->subMinute()]);

        $this->assertSame('expired', $this->refusal(fn () => $this->service()->approve($tenantId, $proposal->id, $user)));
        $this->assertSame('10.000', $this->level($tenantId, $productId));
        $this->assertSame(ProposalStatus::Expired->value, DB::table('ai_action_proposals')->where('id', $proposal->id)->value('status'));
    }

    public function test_taking_the_permission_away_stops_the_execution_without_a_change(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        $proposal = $this->service()->propose($this->principal($user, $tenantId), 'stock_adjustment', $this->payload($locationId, $productId));
        DB::table('core_model_has_roles')->where('model_id', $user->id)->where('tenant_id', $tenantId)->delete();

        $this->assertSame('permission_denied', $this->refusal(fn () => $this->service()->approve($tenantId, $proposal->id, $user)));
        $this->assertSame('10.000', $this->level($tenantId, $productId));
        $this->assertSame(ProposalStatus::Pending->value, DB::table('ai_action_proposals')->where('id', $proposal->id)->value('status'));
    }

    public function test_the_flag_closes_the_approval(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        $proposal = $this->service()->propose($this->principal($user, $tenantId), 'stock_adjustment', $this->payload($locationId, $productId));

        $this->disableFeature('ai.actions');
        $this->assertSame('feature_disabled', $this->refusal(fn () => $this->service()->approve($tenantId, $proposal->id, $user)));

        $this->assertSame('10.000', $this->level($tenantId, $productId));
        $this->assertSame(ProposalStatus::Pending->value, DB::table('ai_action_proposals')->where('id', $proposal->id)->value('status'));
    }

    public function test_a_stock_that_changed_meanwhile_stops_the_execution_without_a_change(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario('5.000');
        $proposal = $this->service()->propose($this->principal($user, $tenantId), 'stock_adjustment', $this->payload($locationId, $productId, '-4'));
        DB::table('inventory_stock_levels')->where('tenant_id', $tenantId)->where('product_id', $productId)->update(['quantity' => '1.000']);

        $this->assertSame('state_changed', $this->refusal(fn () => $this->service()->approve($tenantId, $proposal->id, $user)));
        $this->assertSame('1.000', $this->level($tenantId, $productId));
        $this->assertSame(0, DB::table('inventory_stock_movements')->where('tenant_id', $tenantId)->count());
        $row = DB::table('ai_action_proposals')->where('id', $proposal->id)->first();
        $this->assertSame(ProposalStatus::Failed->value, $row->status);
        $this->assertSame('state_changed', $row->failure_reason);
    }

    public function test_the_preview_is_calculated_from_the_stored_parameters(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario('10.000');
        $proposal = $this->service()->propose($this->principal($user, $tenantId), 'stock_adjustment', $this->payload($locationId, $productId, '2.5'));

        $preview = $this->app->make(ManagesTenantContext::class)->runAs($tenantId, fn (): array => $this->service()->preview(ActionProposal::query()->findOrFail($proposal->id)));

        $this->assertSame('10.000', $preview['current_quantity']);
        $this->assertSame('2.500', $preview['change']);
        $this->assertSame('12.500', $preview['resulting_quantity']);
        $this->assertSame(['product_name', 'product_sku', 'location_name', 'current_quantity', 'change', 'resulting_quantity'], array_keys($preview));
    }

    public function test_the_expiry_command_closes_overdue_proposals_and_deletes_old_decided_ones(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario('100.000');
        $principal = $this->principal($user, $tenantId);
        $overdue = $this->service()->propose($principal, 'stock_adjustment', $this->payload($locationId, $productId, '-1'));
        $fresh = $this->service()->propose($principal, 'stock_adjustment', $this->payload($locationId, $productId, '-2'));
        $old = $this->service()->propose($principal, 'stock_adjustment', $this->payload($locationId, $productId, '-3'));
        $this->service()->reject($tenantId, $old->id, $user);
        DB::table('ai_action_proposals')->where('id', $overdue->id)->update(['expires_at' => CarbonImmutable::now()->subMinute()]);
        DB::table('ai_action_proposals')->where('id', $old->id)->update(['updated_at' => CarbonImmutable::now()->subDays(120)]);

        Artisan::call('ft:ai:expire-proposals', ['--dry-run' => true]);
        $this->assertSame(3, DB::table('ai_action_proposals')->count());
        $this->assertSame(ProposalStatus::Pending->value, DB::table('ai_action_proposals')->where('id', $overdue->id)->value('status'));

        Artisan::call('ft:ai:expire-proposals');

        $this->assertSame(ProposalStatus::Expired->value, DB::table('ai_action_proposals')->where('id', $overdue->id)->value('status'));
        $this->assertSame(ProposalStatus::Pending->value, DB::table('ai_action_proposals')->where('id', $fresh->id)->value('status'));
        $this->assertNull(DB::table('ai_action_proposals')->where('id', $old->id)->first());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'ai.proposal.expired')->where('tenant_id', $tenantId)->count());
    }

    public function test_the_tenant_purge_removes_only_its_own_proposals(): void
    {
        [$tenantId, $user, $locationId, $productId] = $this->scenario();
        [$otherTenant, $otherUser] = $this->tenantWithMember();
        $otherProduct = $this->product($otherTenant, 'OTHER-1');
        $this->stock($otherTenant, $otherProduct, '5.000');
        $this->service()->propose($this->principal($user, $tenantId), 'stock_adjustment', $this->payload($locationId, $productId));
        $this->service()->propose($this->principal($otherUser, $otherTenant), 'stock_adjustment', $this->payload($this->locationOf($otherTenant), $otherProduct, '-1'));

        $this->app->make(AiDataPurger::class)->purge($tenantId);

        $this->assertSame(0, DB::table('ai_action_proposals')->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, DB::table('ai_action_proposals')->where('tenant_id', $otherTenant)->count());
    }
}
