<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Tools;

use FountainTrade\Ai\Tests\Support\EchoTool;
use FountainTrade\Ai\Tests\Support\FailingTool;
use FountainTrade\Ai\Tests\Support\InteractsWithAiTenants;
use FountainTrade\Ai\Tests\Support\PersonalProbeTool;
use FountainTrade\Ai\Tests\Support\TenantProbeTool;
use FountainTrade\Ai\Tools\Principal;
use FountainTrade\Ai\Tools\ToolOutcome;
use FountainTrade\Ai\Tools\ToolRegistry;
use FountainTrade\Ai\Tools\ToolRisk;
use FountainTrade\Ai\Tools\ToolRunner;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

final class ToolRunnerTest extends TestCase
{
    use InteractsWithAiTenants;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableFeature('ai.tools');
        EchoTool::$executions = 0;
    }

    /**
     * @param  class-string  ...$tools
     */
    private function runner(string ...$tools): ToolRunner
    {
        $registry = new ToolRegistry;

        foreach ($tools as $tool) {
            $registry->register($tool);
        }

        return $this->app->make(ToolRunner::class, ['registry' => $registry]);
    }

    public function test_it_runs_a_tool_for_a_permitted_member(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();

        $result = $this->runner(EchoTool::class)->run(new Principal($user->id, $tenantId), 'echo_rows', ['count' => 2]);

        $this->assertSame(ToolOutcome::Ok, $result->outcome);
        $this->assertCount(2, $result->rows);
        $this->assertSame(1, EchoTool::$executions);
    }

    public function test_an_unknown_tool_is_invalid(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();

        $result = $this->runner(EchoTool::class)->run(new Principal($user->id, $tenantId), 'drop_all_tables', []);

        $this->assertSame(ToolOutcome::Invalid, $result->outcome);
        $this->assertSame('unknown_tool', $result->reason);
        $this->assertSame(0, EchoTool::$executions);
    }

    public function test_it_filters_the_output_to_the_allowlist_and_the_row_cap(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();

        $result = $this->runner(EchoTool::class)->run(new Principal($user->id, $tenantId), 'echo_rows', ['count' => 5]);

        $this->assertCount(3, $result->rows);
        $this->assertTrue($result->truncated);
        $this->assertSame(['id' => 1, 'text' => 'abcde'], $result->rows[0]);
        $this->assertSame(['id' => 99], $result->summary);
        $this->assertSame(['text'], $result->untrustedFields);
        $this->assertSame(['text'], $result->toArray()['untrusted_text_fields']);
    }

    public function test_a_tool_failure_is_reported_without_its_message(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $log = Log::spy();

        $result = $this->runner(FailingTool::class)->run(new Principal($user->id, $tenantId), 'failing_probe', ['mode' => 'crash']);

        $this->assertSame(ToolOutcome::Error, $result->outcome);
        $this->assertSame('tool_failed', $result->reason);
        $this->assertStringNotContainsString(FailingTool::CANARY, (string) json_encode($result->toArray()));
        $log->shouldHaveReceived('warning')->once()->with('ai.tool_failed', ['tool' => 'failing_probe', 'exception' => RuntimeException::class]);
    }

    public function test_a_tool_can_reject_its_input_after_the_schema_check(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();

        $result = $this->runner(FailingTool::class)->run(new Principal($user->id, $tenantId), 'failing_probe', ['mode' => 'reject']);

        $this->assertSame(ToolOutcome::Invalid, $result->outcome);
        $this->assertSame(['mode'], $result->invalidFields);
    }

    public function test_invalid_input_never_reaches_the_tool(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $runner = $this->runner(EchoTool::class);
        $principal = new Principal($user->id, $tenantId);

        $tooMany = $runner->run($principal, 'echo_rows', ['count' => 11]);
        $foreignTenant = $runner->run($principal, 'echo_rows', ['count' => 1, 'tenant_id' => 99]);
        $missing = $runner->run($principal, 'echo_rows', []);

        $this->assertSame(['count'], $tooMany->invalidFields);
        $this->assertSame(['tenant_id'], $foreignTenant->invalidFields);
        $this->assertSame(['count'], $missing->invalidFields);
        $this->assertSame(ToolOutcome::Invalid, $tooMany->outcome);
        $this->assertSame(0, EchoTool::$executions);
    }

    public function test_a_denied_call_is_not_validated_or_executed(): void
    {
        [$tenantId, $user] = $this->tenantWithMember(null);

        $result = $this->runner(EchoTool::class)->run(new Principal($user->id, $tenantId), 'echo_rows', ['count' => 999]);

        $this->assertSame(ToolOutcome::Denied, $result->outcome);
        $this->assertSame([], $result->invalidFields);
        $this->assertSame(0, EchoTool::$executions);
    }

    public function test_the_platform_flag_is_the_kill_switch(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $this->disableFeature('ai.tools');

        $result = $this->runner(EchoTool::class)->run(new Principal($user->id, $tenantId), 'echo_rows', ['count' => 1]);

        $this->assertSame(ToolOutcome::Denied, $result->outcome);
        $this->assertSame('feature_disabled', $result->reason);
        $this->assertSame(0, EchoTool::$executions);
    }

    public function test_the_flag_can_be_enabled_for_one_tenant_only(): void
    {
        [$enabledTenant, $enabledUser] = $this->tenantWithMember();
        [$otherTenant, $otherUser] = $this->tenantWithMember();
        $this->disableFeature('ai.tools');
        $this->enableFeature('ai.tools', FeatureScope::tenant($enabledTenant));
        $runner = $this->runner(EchoTool::class);

        $this->assertSame(ToolOutcome::Ok, $runner->run(new Principal($enabledUser->id, $enabledTenant), 'echo_rows', ['count' => 1])->outcome);
        $this->assertSame(ToolOutcome::Denied, $runner->run(new Principal($otherUser->id, $otherTenant), 'echo_rows', ['count' => 1])->outcome);
    }

    public function test_the_ai_addon_is_required(): void
    {
        [$tenantId, $user] = $this->tenantWithMember(withAi: false);

        $result = $this->runner(EchoTool::class)->run(new Principal($user->id, $tenantId), 'echo_rows', ['count' => 1]);

        $this->assertSame(ToolOutcome::Denied, $result->outcome);
        $this->assertSame('module_not_entitled', $result->reason);
    }

    public function test_the_module_of_the_tool_is_required(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $this->app->make(Entitlements::class)->disableModuleForTenant($tenantId, 'catalog');

        $result = $this->runner(EchoTool::class)->run(new Principal($user->id, $tenantId), 'echo_rows', ['count' => 1]);

        $this->assertSame(ToolOutcome::Denied, $result->outcome);
        $this->assertSame('module_not_entitled', $result->reason);
    }

    public function test_the_scope_must_cover_the_risk_class_of_the_tool(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $runner = $this->runner(PersonalProbeTool::class);

        $narrow = $runner->run(new Principal($user->id, $tenantId), 'personal_probe', []);
        $wide = $runner->run(new Principal($user->id, $tenantId, [ToolRisk::Read, ToolRisk::ReadPersonal]), 'personal_probe', []);

        $this->assertSame(ToolOutcome::Denied, $narrow->outcome);
        $this->assertSame('scope_denied', $narrow->reason);
        $this->assertSame(ToolOutcome::Ok, $wide->outcome);
    }

    public function test_a_member_without_the_permission_is_denied(): void
    {
        [$tenantId, $user] = $this->tenantWithMember(null);

        $result = $this->runner(EchoTool::class)->run(new Principal($user->id, $tenantId), 'echo_rows', ['count' => 1]);

        $this->assertSame(ToolOutcome::Denied, $result->outcome);
        $this->assertSame('permission_denied', $result->reason);
    }

    public function test_taking_the_permission_away_applies_to_the_next_call(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $runner = $this->runner(EchoTool::class);
        $principal = new Principal($user->id, $tenantId);

        $before = $runner->run($principal, 'echo_rows', ['count' => 1]);
        DB::table('core_model_has_roles')->where('model_id', $user->id)->where('tenant_id', $tenantId)->delete();
        $after = $runner->run($principal, 'echo_rows', ['count' => 1]);

        $this->assertSame(ToolOutcome::Ok, $before->outcome);
        $this->assertSame(ToolOutcome::Denied, $after->outcome);
        $this->assertSame('permission_denied', $after->reason);
    }

    public function test_a_member_of_another_tenant_is_denied(): void
    {
        [$ownTenant, $user] = $this->tenantWithMember();
        [$otherTenant] = $this->tenantWithMember();

        $result = $this->runner(EchoTool::class)->run(new Principal($user->id, $otherTenant), 'echo_rows', ['count' => 1]);

        $this->assertNotSame($ownTenant, $otherTenant);
        $this->assertSame(ToolOutcome::Denied, $result->outcome);
        $this->assertSame('permission_denied', $result->reason);
    }

    public function test_an_unknown_user_is_denied(): void
    {
        [$tenantId] = $this->tenantWithMember();

        $result = $this->runner(EchoTool::class)->run(new Principal(987654321, $tenantId), 'echo_rows', ['count' => 1]);

        $this->assertSame(ToolOutcome::Denied, $result->outcome);
        $this->assertSame('permission_denied', $result->reason);
    }

    public function test_the_tool_runs_in_the_tenant_of_the_principal_and_the_context_is_restored(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        [$ambientTenant] = $this->tenantWithMember();
        $context = $this->app->make(ManagesTenantContext::class);
        $context->set((string) $ambientTenant);

        $result = $this->runner(TenantProbeTool::class)->run(new Principal($user->id, $tenantId), 'tenant_probe', []);

        $this->assertSame([['tenant_id' => $tenantId]], $result->rows);
        $this->assertSame((string) $ambientTenant, $this->app->make(TenantContext::class)->currentTenantId());
    }
}
