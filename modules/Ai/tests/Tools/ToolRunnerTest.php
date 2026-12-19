<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tests\Tools;

use ArrayObject;
use FountainTrade\Ai\Models\ToolCall;
use FountainTrade\Ai\Tests\Support\EchoTool;
use FountainTrade\Ai\Tests\Support\FailingTool;
use FountainTrade\Ai\Tests\Support\InteractsWithAiTenants;
use FountainTrade\Ai\Tests\Support\LongStringTool;
use FountainTrade\Ai\Tests\Support\PersonalProbeTool;
use FountainTrade\Ai\Tests\Support\TenantProbeTool;
use FountainTrade\Ai\Tools\Principal;
use FountainTrade\Ai\Tools\Surface;
use FountainTrade\Ai\Tools\ToolOutcome;
use FountainTrade\Ai\Tools\ToolRegistry;
use FountainTrade\Ai\Tools\ToolRisk;
use FountainTrade\Ai\Tools\ToolRunner;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccess;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessLog;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use LogicException;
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

    public function test_a_personal_data_tool_does_not_run_on_the_external_surface_even_with_a_wide_scope(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $runner = $this->runner(PersonalProbeTool::class);
        $scopes = [ToolRisk::Read, ToolRisk::ReadPersonal];

        $external = $runner->run(new Principal($user->id, $tenantId, $scopes, Surface::Mcp, tokenKeyId: 'surfacekey01'), 'personal_probe', []);
        $internal = $runner->run(new Principal($user->id, $tenantId, $scopes, Surface::Assistant), 'personal_probe', []);

        $this->assertSame(ToolOutcome::Denied, $external->outcome);
        $this->assertSame('surface_denied', $external->reason);
        $this->assertSame([], $external->rows);
        $this->assertSame(ToolOutcome::Ok, $internal->outcome);
        $this->assertSame(['denied', 'ok'], DB::table('ai_tool_calls')->where('tenant_id', $tenantId)->orderBy('id')->pluck('outcome')->all());
        $this->assertSame('mcp', DB::table('ai_tool_calls')->where('tenant_id', $tenantId)->orderBy('id')->value('surface'));
    }

    public function test_a_read_tool_runs_on_the_external_surface(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();

        $result = $this->runner(EchoTool::class)->run(new Principal($user->id, $tenantId, surface: Surface::Mcp, tokenKeyId: 'surfacekey02'), 'echo_rows', ['count' => 1]);

        $this->assertSame(ToolOutcome::Ok, $result->outcome);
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

    public function test_every_outcome_writes_exactly_one_call_log_row_without_content(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        [, $outsider] = $this->tenantWithMember(null);
        $runner = $this->runner(EchoTool::class, FailingTool::class);
        $principal = new Principal($user->id, $tenantId);
        $canary = 'canary-label-9f3a';

        $runner->run($principal, 'echo_rows', ['count' => 2, 'label' => $canary]);
        $runner->run($principal, 'echo_rows', ['count' => 99, 'label' => $canary]);
        $runner->run($principal, 'failing_probe', ['mode' => 'crash']);
        $runner->run($principal, 'drop_all_tables', ['label' => $canary]);
        $runner->run(new Principal($outsider->id, $tenantId), 'echo_rows', ['count' => 1, 'label' => $canary]);

        $rows = DB::table('ai_tool_calls')->where('tenant_id', $tenantId)->orderBy('id')->get();

        $this->assertSame(['ok', 'invalid', 'error', 'invalid', 'denied'], $rows->pluck('outcome')->all());
        $this->assertSame(['echo_rows', 'echo_rows', 'failing_probe', '(unknown)', 'echo_rows'], $rows->pluck('tool')->all());
        $this->assertSame([2, 0, 0, 0, 0], $rows->pluck('rows_returned')->map(static fn (mixed $count): int => (int) $count)->all());
        $this->assertSame(['read', 'read', 'read', null, 'read'], $rows->pluck('risk')->all());
        $this->assertSame('permission_denied', $rows[4]->reason);
        $this->assertStringNotContainsString($canary, (string) json_encode($rows->all()));
        $this->assertStringNotContainsString(FailingTool::CANARY, (string) json_encode($rows->all()));

        foreach ($rows as $row) {
            $this->assertSame(64, strlen((string) $row->arguments_hash));
            $this->assertSame('assistant', $row->surface);
            $this->assertNull($row->token_key_id);
            $this->assertNotSame('', (string) $row->request_id);
        }
    }

    public function test_the_call_log_row_carries_the_surface_the_token_and_the_request(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();

        $this->runner(EchoTool::class)->run(
            new Principal($user->id, $tenantId, surface: Surface::Mcp, tokenKeyId: 'AbC123xyz789', conversationId: 41, requestId: 'req-0001'),
            'echo_rows',
            ['count' => 1],
        );

        $row = DB::table('ai_tool_calls')->where('tenant_id', $tenantId)->first();

        $this->assertNotNull($row);
        $this->assertSame('mcp', $row->surface);
        $this->assertSame('AbC123xyz789', $row->token_key_id);
        $this->assertSame(41, (int) $row->conversation_id);
        $this->assertSame('req-0001', $row->request_id);
        $this->assertSame($user->id, (int) $row->user_id);
    }

    public function test_the_argument_hash_ignores_key_order_and_differs_for_other_arguments(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $runner = $this->runner(EchoTool::class);
        $principal = new Principal($user->id, $tenantId);

        $runner->run($principal, 'echo_rows', ['count' => 1, 'label' => 'a']);
        $runner->run($principal, 'echo_rows', ['label' => 'a', 'count' => 1]);
        $runner->run($principal, 'echo_rows', ['count' => 1, 'label' => 'b']);

        $hashes = DB::table('ai_tool_calls')->where('tenant_id', $tenantId)->orderBy('id')->pluck('arguments_hash')->all();

        $this->assertSame($hashes[0], $hashes[1]);
        $this->assertNotSame($hashes[0], $hashes[2]);
        $this->assertStringNotContainsString('"label"', implode('', $hashes));
    }

    public function test_the_call_log_row_is_tenant_scoped_and_insert_only(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        [$otherTenant] = $this->tenantWithMember();
        $this->runner(EchoTool::class)->run(new Principal($user->id, $tenantId), 'echo_rows', ['count' => 1]);

        $call = ToolCall::forTenant($tenantId, static fn () => ToolCall::query()->firstOrFail());
        $visibleToOther = ToolCall::forTenant($otherTenant, static fn (): int => ToolCall::query()->count());

        $this->assertSame($tenantId, $call->tenant_id);
        $this->assertSame(0, $visibleToOther);

        $this->expectException(LogicException::class);
        ToolCall::forTenant($tenantId, static function () use ($call): void {
            $call->rows_returned = 99;
            $call->save();
        });
    }

    public function test_a_result_is_not_released_when_its_call_log_row_cannot_be_written(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        Event::listen('eloquent.creating: '.ToolCall::class, static function (): void {
            throw new RuntimeException('log store down');
        });

        $result = $this->runner(EchoTool::class)->run(new Principal($user->id, $tenantId), 'echo_rows', ['count' => 2]);

        $this->assertSame(ToolOutcome::Error, $result->outcome);
        $this->assertSame('call_log_failed', $result->reason);
        $this->assertSame([], $result->rows);
        $this->assertStringNotContainsString('log store down', (string) json_encode($result->toArray()));
    }

    public function test_exceeding_the_user_limit_gives_a_limited_result_without_running_the_tool(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $colleague = $this->addMember($tenantId, SystemRole::Owner);
        config(['ai.limits.user_per_minute' => 2]);
        $runner = $this->runner(EchoTool::class);
        $principal = new Principal($user->id, $tenantId);

        $first = $runner->run($principal, 'echo_rows', ['count' => 1]);
        $second = $runner->run($principal, 'echo_rows', ['count' => 1]);
        $third = $runner->run($principal, 'echo_rows', ['count' => 1]);
        $other = $runner->run(new Principal($colleague->id, $tenantId), 'echo_rows', ['count' => 1]);

        $this->assertSame(ToolOutcome::Ok, $first->outcome);
        $this->assertSame(ToolOutcome::Ok, $second->outcome);
        $this->assertSame(ToolOutcome::Limited, $third->outcome);
        $this->assertSame('rate_limited', $third->reason);
        $this->assertGreaterThanOrEqual(1, $third->retryAfter);
        $this->assertSame([], $third->rows);
        $this->assertSame(3, EchoTool::$executions);
        $this->assertSame(ToolOutcome::Ok, $other->outcome);
        $this->assertSame(['ok', 'ok', 'limited', 'ok'], DB::table('ai_tool_calls')->where('tenant_id', $tenantId)->orderBy('id')->pluck('outcome')->all());
        $this->assertSame($third->retryAfter, $third->toArray()['retry_after']);
    }

    public function test_exceeding_the_tenant_limit_limits_every_member_of_that_tenant_only(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $colleague = $this->addMember($tenantId, SystemRole::Owner);
        [$otherTenant, $otherUser] = $this->tenantWithMember();
        config(['ai.limits.tenant_per_minute' => 2]);
        $runner = $this->runner(EchoTool::class);

        $runner->run(new Principal($user->id, $tenantId), 'echo_rows', ['count' => 1]);
        $runner->run(new Principal($colleague->id, $tenantId), 'echo_rows', ['count' => 1]);
        $limited = $runner->run(new Principal($user->id, $tenantId), 'echo_rows', ['count' => 1]);
        $otherTenantResult = $runner->run(new Principal($otherUser->id, $otherTenant), 'echo_rows', ['count' => 1]);

        $this->assertSame(ToolOutcome::Limited, $limited->outcome);
        $this->assertSame(ToolOutcome::Ok, $otherTenantResult->outcome);
        $this->assertSame(3, EchoTool::$executions);
    }

    public function test_exceeding_the_token_limit_limits_that_token_only(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        config(['ai.limits.key_per_minute' => 1]);
        $keyOne = 'k1'.bin2hex(random_bytes(5));
        $keyTwo = 'k2'.bin2hex(random_bytes(5));
        $runner = $this->runner(EchoTool::class);
        $tokenOne = new Principal($user->id, $tenantId, surface: Surface::Mcp, tokenKeyId: $keyOne);
        $tokenTwo = new Principal($user->id, $tenantId, surface: Surface::Mcp, tokenKeyId: $keyTwo);

        $runner->run($tokenOne, 'echo_rows', ['count' => 1]);
        $limited = $runner->run($tokenOne, 'echo_rows', ['count' => 1]);
        $other = $runner->run($tokenTwo, 'echo_rows', ['count' => 1]);

        $this->assertSame(ToolOutcome::Limited, $limited->outcome);
        $this->assertSame(ToolOutcome::Ok, $other->outcome);
    }

    public function test_the_limiter_does_not_hide_a_denial(): void
    {
        [$tenantId, $user] = $this->tenantWithMember(null);
        config(['ai.limits.user_per_minute' => 1]);
        $runner = $this->runner(EchoTool::class);
        $principal = new Principal($user->id, $tenantId);

        $results = [$runner->run($principal, 'echo_rows', ['count' => 1]), $runner->run($principal, 'echo_rows', ['count' => 1])];

        $this->assertSame(['permission_denied', 'permission_denied'], array_map(static fn ($result): ?string => $result->reason, $results));
    }

    public function test_a_non_text_string_field_is_capped_and_stripped_of_control_characters(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();

        $result = $this->runner(LongStringTool::class)->run(new Principal($user->id, $tenantId), 'long_string_probe', []);

        $this->assertSame(ToolOutcome::Ok, $result->outcome);
        $this->assertSame(500, mb_strlen((string) $result->rows[0]['code']));
        $this->assertStringStartsWith('abxxx', (string) $result->rows[0]['code']);
        $this->assertSame(['note'], $result->untrustedFields);
    }

    public function test_a_personal_data_tool_records_the_access_without_values(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        /** @var ArrayObject<int, PersonalDataAccess> $recorded */
        $recorded = new ArrayObject;
        $this->app->instance(PersonalDataAccessLog::class, new class($recorded) implements PersonalDataAccessLog
        {
            /**
             * @param  ArrayObject<int, PersonalDataAccess>  $recorded
             */
            public function __construct(private ArrayObject $recorded) {}

            public function record(PersonalDataAccess $access): void
            {
                $this->recorded->append($access);
            }
        });

        $result = $this->runner(PersonalProbeTool::class)->run(new Principal($user->id, $tenantId, [ToolRisk::Read, ToolRisk::ReadPersonal]), 'personal_probe', []);

        $this->assertSame(ToolOutcome::Ok, $result->outcome);
        $this->assertCount(1, $recorded);
        $this->assertSame('probe_subject', $recorded[0]->subjectType);
        $this->assertSame(1, $recorded[0]->count);
        $this->assertSame('ai_tool:personal_probe', $recorded[0]->purpose);
        $this->assertSame($tenantId, $recorded[0]->tenantId);
        $this->assertSame($user->id, $recorded[0]->actorId);
        $this->assertSame(['id'], $recorded[0]->fields);
    }

    public function test_a_denied_personal_data_call_records_no_access_but_is_logged(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $auditBefore = DB::table('core_audit_logs')->where('action', 'like', 'privacy.access.%')->count();

        $result = $this->runner(PersonalProbeTool::class)->run(new Principal($user->id, $tenantId), 'personal_probe', []);

        $this->assertSame(ToolOutcome::Denied, $result->outcome);
        $this->assertSame($auditBefore, DB::table('core_audit_logs')->where('action', 'like', 'privacy.access.%')->count());
        $this->assertSame('denied', DB::table('ai_tool_calls')->where('tenant_id', $tenantId)->value('outcome'));
    }

    public function test_personal_data_is_not_released_when_the_access_cannot_be_recorded(): void
    {
        [$tenantId, $user] = $this->tenantWithMember();
        $this->app->instance(PersonalDataAccessLog::class, new class implements PersonalDataAccessLog
        {
            public function record(PersonalDataAccess $access): void
            {
                throw new RuntimeException('audit down');
            }
        });

        $result = $this->runner(PersonalProbeTool::class)->run(new Principal($user->id, $tenantId, [ToolRisk::Read, ToolRisk::ReadPersonal]), 'personal_probe', []);

        $this->assertSame(ToolOutcome::Error, $result->outcome);
        $this->assertSame('access_log_failed', $result->reason);
        $this->assertSame([], $result->rows);
    }
}
