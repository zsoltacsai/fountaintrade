<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests;

use FountainTrade\Ai\Console\PruneToolCallsCommand;
use FountainTrade\Ai\Privacy\AiRetentionRules;
use FountainTrade\Ai\Services\AiDataPurger;
use FountainTrade\Ai\Tests\Support\InteractsWithAiTenants;
use FountainTrade\Core\Contracts\Privacy\RetentionAction;
use FountainTrade\Core\Contracts\Privacy\RetentionPeriodKind;
use FountainTrade\Core\Contracts\Privacy\RetentionRule;
use FountainTrade\Core\Contracts\Privacy\RetentionRuleSource;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ToolCallRetentionTest extends TestCase
{
    use InteractsWithAiTenants;
    use RefreshDatabase;

    private function logRow(int $tenantId, int $userId, string $occurredAt): void
    {
        DB::table('ai_tool_calls')->insert([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'surface' => 'assistant',
            'tool' => 'search_products',
            'risk' => 'read',
            'arguments_hash' => str_repeat('a', 64),
            'outcome' => 'ok',
            'rows_returned' => 1,
            'duration_ms' => 3,
            'request_id' => 'req-'.bin2hex(random_bytes(4)),
            'occurred_at' => $occurredAt,
        ]);
    }

    public function test_the_prune_command_deletes_only_the_rows_past_the_retention(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        config(['ai.calls.retention_days' => 30]);
        $this->logRow($tenantId, $user->id, now()->subDays(31)->toDateTimeString());
        $this->logRow($tenantId, $user->id, now()->subDays(45)->toDateTimeString());
        $this->logRow($tenantId, $user->id, now()->subDays(29)->toDateTimeString());

        $this->assertSame(0, Artisan::call(PruneToolCallsCommand::NAME));
        $this->assertStringContainsString('Deleted 2 tool call log rows', Artisan::output());

        $this->assertSame(1, DB::table('ai_tool_calls')->count());
    }

    public function test_a_dry_run_and_a_disabled_retention_delete_nothing(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        config(['ai.calls.retention_days' => 30]);
        $this->logRow($tenantId, $user->id, now()->subDays(100)->toDateTimeString());

        $this->assertSame(0, Artisan::call(PruneToolCallsCommand::NAME, ['--dry-run' => true]));
        $this->assertStringContainsString('Would delete 1 tool call log rows', Artisan::output());
        config(['ai.calls.retention_days' => 0]);
        $this->assertSame(0, Artisan::call(PruneToolCallsCommand::NAME));
        $this->assertStringContainsString('retention is disabled', Artisan::output());

        $this->assertSame(1, DB::table('ai_tool_calls')->count());
    }

    public function test_the_days_option_overrides_the_configured_retention(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $this->logRow($tenantId, $user->id, now()->subDays(10)->toDateTimeString());

        $this->assertSame(0, Artisan::call(PruneToolCallsCommand::NAME, ['--days' => 5]));

        $this->assertSame(0, DB::table('ai_tool_calls')->count());
    }

    public function test_the_prune_command_runs_daily(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(static fn (Event $event): bool => str_contains($event->command ?? '', PruneToolCallsCommand::NAME));

        $this->assertCount(1, $events);
        $this->assertSame('45 3 * * *', $events->first()?->expression);
    }

    public function test_the_retention_rule_is_published_and_enforced_by_the_command(): void
    {
        config(['ai.calls.retention_days' => 120]);
        $rules = [];

        foreach ($this->app->tagged(RetentionRuleSource::TAG) as $source) {
            $this->assertInstanceOf(RetentionRuleSource::class, $source);

            foreach ($source->rules() as $rule) {
                $rules[$rule->id] = $rule;
            }
        }

        $this->assertInstanceOf(RetentionRule::class, $rules[AiRetentionRules::TOOL_CALLS] ?? null);
        $rule = $rules[AiRetentionRules::TOOL_CALLS];
        $this->assertSame(RetentionPeriodKind::Days, $rule->periodKind);
        $this->assertSame(120, $rule->days);
        $this->assertSame(RetentionAction::Delete, $rule->action);
        $this->assertSame(PruneToolCallsCommand::NAME, $rule->enforcedBy);
        $this->assertArrayHasKey(PruneToolCallsCommand::NAME, $this->app->make(Kernel::class)->all());
    }

    public function test_the_purger_removes_only_the_rows_of_the_tenant(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        [$otherTenant, $otherUser] = $this->tenantWithMember();
        $this->logRow($tenantId, $user->id, now()->toDateTimeString());
        $this->logRow($tenantId, $user->id, now()->toDateTimeString());
        $this->logRow($otherTenant, $otherUser->id, now()->toDateTimeString());

        $removed = $this->app->make(AiDataPurger::class)->purge($tenantId);

        $this->assertSame(2, $removed);
        $this->assertSame(0, DB::table('ai_tool_calls')->where('tenant_id', $tenantId)->count());
        $this->assertSame(1, DB::table('ai_tool_calls')->where('tenant_id', $otherTenant)->count());
    }

    public function test_the_purger_is_part_of_the_tenant_purge(): void
    {
        $modules = [];

        foreach ($this->app->tagged(TenantDataPurger::TAG) as $purger) {
            $this->assertInstanceOf(TenantDataPurger::class, $purger);
            $modules[] = $purger->module();
        }

        $this->assertContains('ai', $modules);
    }
}
