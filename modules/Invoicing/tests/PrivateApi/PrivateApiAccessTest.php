<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\PrivateApi;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiException;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiScope;
use FountainTrade\Invoicing\Models\PrivateApiGrant;
use FountainTrade\Invoicing\Models\PrivateApiToken;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithPrivateApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PrivateApiAccessTest extends TestCase
{
    use InteractsWithPrivateApi;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enablePrivateApi();
    }

    public function test_only_the_hash_of_the_secret_is_stored_and_the_raw_token_is_shown_once(): void
    {
        $access = $this->serviceAccess();
        $raw = $access['raw'];
        [, $secret] = explode('.', $raw);
        $row = DB::table('invoicing_api_tokens')->where('id', $access['issued']->token->id)->first();

        $this->assertMatchesRegularExpression('/^vdl_[a-f0-9]{12}\.[A-Za-z0-9_-]{43}$/', $raw);
        $this->assertSame(hash('sha256', $secret), $row->secret_hash);
        $this->assertSame($access['issued']->token->keyId, $row->key_id);

        foreach ((array) $row as $value) {
            $this->assertStringNotContainsString($secret, (string) $value);
        }

        $this->assertStringNotContainsString($secret, json_encode($access['issued']->token, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($secret, print_r($access['issued'], true));
        $this->assertStringNotContainsString($secret, json_encode($this->access()->grant($access['grant']->id), JSON_THROW_ON_ERROR));
    }

    public function test_the_issued_token_cannot_be_serialized(): void
    {
        $this->expectException(\LogicException::class);

        serialize($this->serviceAccess()['issued']);
    }

    public function test_a_grant_needs_a_verified_active_member_with_the_required_permissions(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        [, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        [$otherTenantId] = $this->tenantWithMember(SystemRole::Manager);
        $unverified = User::factory()->unverified()->create();
        DB::table('core_tenant_user')->insert(['tenant_id' => $tenantId, 'user_id' => $unverified->id, 'status' => 'active', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $expiry = CarbonImmutable::now()->addDays(10);
        $attempt = fn (int $userId, int $tenant): array => $this->problemsOf(fn () => $this->access()->createGrant($this->administrator()->id, $userId, $tenant, PrivateApiScope::values(), $expiry, 'test', 10));

        $this->assertContains('not_active_member', $attempt($manager->id, $otherTenantId));
        $this->assertContains('not_active_member', $attempt($cashier->id, $tenantId));
        $this->assertContains('email_unverified', $attempt($unverified->id, $tenantId));

        DB::table('tenants')->where('id', $tenantId)->update(['status' => 'suspended']);
        $this->assertContains('tenant_not_active', $attempt($manager->id, $tenantId));

        $this->assertSame(0, PrivateApiGrant::query()->count());
    }

    public function test_a_role_without_the_manage_permission_cannot_get_the_create_scope(): void
    {
        [$tenantId, $accountant] = $this->tenantWithMember(SystemRole::Accountant);

        $problems = $this->problemsOf(fn () => $this->access()->createGrant($this->administrator()->id, $accountant->id, $tenantId, PrivateApiScope::values(), CarbonImmutable::now()->addDays(5), 'test', 10));

        $this->assertContains('missing_permission:invoices:create', $problems);
        $this->assertContains('missing_permission:invoices:issue', $problems);
        $this->assertNotContains('missing_permission:invoices:read', $problems);
    }

    public function test_candidates_list_the_memberships_with_their_problems(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);

        $options = $this->access()->candidates(strtoupper($manager->email));

        $this->assertCount(1, $options);
        $this->assertSame($tenantId, $options[0]->tenantId);
        $this->assertTrue($options[0]->eligible());
        $this->assertSame([], $this->access()->candidates('nobody@example.test'));
    }

    public function test_a_second_active_grant_for_the_same_pair_is_refused_and_a_revoked_one_is_reused_without_old_tokens(): void
    {
        $access = $this->serviceAccess();
        $admin = $this->administrator();

        try {
            $this->access()->createGrant($admin->id, $access['user']->id, $access['tenantId'], PrivateApiScope::defaults(), CarbonImmutable::now()->addDays(5), 'again', 10);
            $this->fail('A second active grant must be refused.');
        } catch (PrivateApiException $exception) {
            $this->assertSame('grant_exists', $exception->reason);
        }

        $this->access()->revokeGrant($access['grant']->id, $admin->id, 'done');
        $renewed = $this->access()->createGrant($admin->id, $access['user']->id, $access['tenantId'], PrivateApiScope::defaults(), CarbonImmutable::now()->addDays(5), 'renewed', 10);

        $this->assertSame($access['grant']->id, $renewed->id);
        $this->assertSame(1, PrivateApiGrant::query()->count());
        $this->assertNotNull(PrivateApiToken::query()->findOrFail($access['issued']->token->id)->revoked_at);
        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertNotFound();
    }

    public function test_revoking_a_grant_kills_all_its_tokens_at_once(): void
    {
        $access = $this->serviceAccess();
        $second = $this->serviceAccess(clientKey: 'shop-2', tenantId: $access['tenantId'], user: $access['user'], grantId: $access['grant']->id);
        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertOk();
        $this->getJson(self::API.'/self', $this->bearer($second['raw']))->assertOk();

        $this->access()->revokeGrant($access['grant']->id, $this->administrator()->id, 'incident');

        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertNotFound();
        $this->getJson(self::API.'/self', $this->bearer($second['raw']))->assertNotFound();
        $this->assertSame('revoked', $this->access()->grant($access['grant']->id)?->status);
    }

    public function test_token_creation_validates_scopes_expiry_client_and_allowlist(): void
    {
        $access = $this->serviceAccess(ceiling: [PrivateApiScope::InvoicesCreate->value, PrivateApiScope::InvoicesRead->value]);
        $grant = $access['grant'];
        $make = fn (array $overrides = []): string => $this->problemReason(fn () => $this->access()->createToken(...array_replace([
            'grantId' => $grant->id,
            'administratorId' => $this->administrator()->id,
            'name' => 'Another',
            'clientKey' => 'another',
            'scopes' => [PrivateApiScope::InvoicesRead->value],
            'ipAllowlist' => [],
            'expiresAt' => $grant->expiresAt,
        ], $overrides)));

        $this->assertSame('invalid_scopes', $make(['scopes' => [PrivateApiScope::InvoicesIssue->value]]));
        $this->assertSame('invalid_scopes', $make(['scopes' => []]));
        $this->assertSame('invalid_expiry', $make(['expiresAt' => $grant->expiresAt->addDay()]));
        $this->assertSame('invalid_expiry', $make(['expiresAt' => CarbonImmutable::now()->subDay()]));
        $this->assertSame('invalid_client_key', $make(['clientKey' => 'Bad Key']));
        $this->assertSame('invalid_name', $make(['name' => '  ']));
        $this->assertSame('invalid_allowlist', $make(['ipAllowlist' => ['not-an-ip']]));
        $this->assertSame('invalid_allowlist', $make(['ipAllowlist' => ['10.0.0.0/40']]));
        $this->assertSame('ok', $make(['ipAllowlist' => ['10.0.0.0/8', '2001:db8::/32']]));
    }

    public function test_at_most_three_tokens_are_active_per_grant(): void
    {
        $access = $this->serviceAccess();
        $this->serviceAccess(clientKey: 'shop-2', tenantId: $access['tenantId'], user: $access['user'], grantId: $access['grant']->id);
        $this->serviceAccess(clientKey: 'shop-3', tenantId: $access['tenantId'], user: $access['user'], grantId: $access['grant']->id);

        $this->assertSame('token_limit_reached', $this->problemReason(fn () => $this->access()->rotateToken($access['issued']->token->id, $this->administrator()->id)));

        $this->access()->revokeToken($access['issued']->token->id, $this->administrator()->id, 'free a slot');
        $this->assertSame('ok', $this->problemReason(fn () => $this->access()->createToken($access['grant']->id, $this->administrator()->id, 'again', 'shop-4', [PrivateApiScope::InvoicesRead->value], [], $access['grant']->expiresAt)));
    }

    public function test_rotation_overlaps_and_shortens_the_old_token(): void
    {
        $access = $this->serviceAccess();
        $rotated = $this->access()->rotateToken($access['issued']->token->id, $this->administrator()->id);

        $this->assertNotSame($access['raw'], $rotated->reveal());
        $this->assertSame('shop-1', $rotated->token->clientKey);
        $this->assertSame($access['issued']->token->scopes, $rotated->token->scopes);
        $old = PrivateApiToken::query()->findOrFail($access['issued']->token->id);
        $this->assertLessThanOrEqual(CarbonImmutable::now()->addDays(7)->addMinute()->getTimestamp(), $old->expires_at->getTimestamp());
        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertOk();
        $this->getJson(self::API.'/self', $this->bearer($rotated->reveal()))->assertOk();

        $this->access()->revokeToken($old->id, $this->administrator()->id, 'rotated');

        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertNotFound();
        $this->getJson(self::API.'/self', $this->bearer($rotated->reveal()))->assertOk();
    }

    public function test_the_lifecycle_is_audited_at_platform_level_without_secrets(): void
    {
        $access = $this->serviceAccess();
        $admin = $this->administrator();
        $rotated = $this->access()->rotateToken($access['issued']->token->id, $admin->id);
        $this->access()->revokeToken($rotated->token->id, $admin->id, 'cleanup');
        $this->access()->revokeGrant($access['grant']->id, $admin->id, 'done');

        $rows = DB::table('core_audit_logs')->where('action', 'like', 'invoicing.private_api.%')->orderBy('id')->get();

        $this->assertSame(
            ['invoicing.private_api.grant.created', 'invoicing.private_api.token.created', 'invoicing.private_api.token.rotated', 'invoicing.private_api.token.revoked', 'invoicing.private_api.grant.revoked'],
            $rows->pluck('action')->all(),
        );

        foreach ($rows as $row) {
            $this->assertNull($row->tenant_id);
            $this->assertNotNull($row->actor_id);
            $this->assertSame($access['tenantId'], json_decode($row->context, true)['target_tenant_id']);
            $this->assertStringNotContainsString(explode('.', $access['raw'])[1], (string) $row->context);
            $this->assertStringNotContainsString(explode('.', $rotated->reveal())[1], (string) $row->context);
        }

        $this->assertSame([], array_filter(
            $this->app->make(AuditLog::class)->recent($access['tenantId']),
            static fn ($record): bool => str_starts_with($record->action, 'invoicing.private_api.'),
        ));
    }

    public function test_the_call_log_is_pruned_by_retention(): void
    {
        $access = $this->serviceAccess();
        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertOk();
        DB::table('invoicing_api_calls')->update(['occurred_at' => CarbonImmutable::now()->subDays(200)]);
        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertOk();

        $before = DB::table('invoicing_api_calls')->count();
        Artisan::call('ft:private-api:prune-calls', ['--dry-run' => true]);
        $this->assertSame($before, DB::table('invoicing_api_calls')->count());
        Artisan::call('ft:private-api:prune-calls');

        $this->assertSame(1, DB::table('invoicing_api_calls')->count());
        $this->assertCount(1, $this->access()->calls($access['grant']->id));
    }

    /**
     * @return list<string>
     */
    private function problemsOf(callable $callback): array
    {
        try {
            $callback();
        } catch (PrivateApiException $exception) {
            return $exception->problems;
        }

        return [];
    }

    private function problemReason(callable $callback): string
    {
        try {
            $callback();
        } catch (PrivateApiException $exception) {
            return $exception->reason;
        }

        return 'ok';
    }
}
