<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\PrivateApi;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiScope;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithPrivateApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

final class PrivateApiAdminTest extends TestCase
{
    use InteractsWithPrivateApi;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['platform.admins' => ['admin@example.com'], 'app.debug' => false]);
        $this->enablePrivateApi();
        $this->admin = User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
            'two_factor_secret' => 'secret',
            'two_factor_confirmed_at' => now(),
            'password' => bcrypt('correct-password'),
        ]);
    }

    public function test_guests_and_regular_users_get_the_plain_404_on_every_route(): void
    {
        [, $member] = $this->tenantWithMember(SystemRole::Owner);
        $routes = [
            ['get', '/admin/integrations'],
            ['get', '/admin/integrations/grants/1'],
            ['post', '/admin/integrations/grants'],
            ['post', '/admin/integrations/grants/1/revoke'],
            ['post', '/admin/integrations/grants/1/tokens'],
            ['post', '/admin/integrations/tokens/1/rotate'],
            ['post', '/admin/integrations/tokens/1/revoke'],
        ];

        foreach ($routes as [$method, $path]) {
            $this->{$method.'Json'}($path)->assertNotFound();
            $this->actingAs($member)->{$method.'Json'}($path)->assertNotFound();
            auth()->logout();
        }

        $this->actingAs($member)->get('/admin/integrations')->assertNotFound();
    }

    public function test_an_administrator_without_two_factor_is_sent_to_the_security_page(): void
    {
        $this->admin->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();

        $this->actingAs($this->admin)->get('/admin/integrations')->assertRedirect(route('security.edit'));
    }

    public function test_the_administrator_sees_the_grants_and_the_candidate_lookup(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);

        $this->actingAs($this->admin)
            ->get('/admin/integrations?email='.urlencode($manager->email))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('admin/integrations/Index')
                ->has('grants', 0)
                ->has('candidates', 1, fn (AssertableInertia $candidate): AssertableInertia => $candidate
                    ->where('tenant_id', $tenantId)
                    ->where('eligible', true)
                    ->etc())
                ->where('api_enabled', true));
    }

    public function test_granting_access_needs_the_password_and_is_audited(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $payload = [
            'user_id' => $manager->id,
            'tenant_id' => $tenantId,
            'scopes' => PrivateApiScope::defaults(),
            'expires_in_days' => 30,
            'daily_issue_limit' => 100,
            'reason' => 'Shop integration',
            'password' => 'wrong',
        ];

        $this->actingAs($this->admin)->post('/admin/integrations/grants', $payload)->assertSessionHasErrors('password');
        $this->assertSame(0, DB::table('invoicing_api_grants')->count());

        $response = $this->actingAs($this->admin)->post('/admin/integrations/grants', [...$payload, 'password' => 'correct-password']);

        $grant = DB::table('invoicing_api_grants')->first();
        $response->assertRedirect(route('admin.integrations.show', ['grant' => $grant->id]));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing.private_api.grant.created')->count());
    }

    public function test_a_grant_is_a_sandbox_by_default_and_live_needs_an_explicit_confirmation(): void
    {
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $payload = [
            'user_id' => $manager->id,
            'tenant_id' => $tenantId,
            'scopes' => PrivateApiScope::values(),
            'expires_in_days' => 30,
            'daily_issue_limit' => 100,
            'reason' => 'Shop integration',
            'password' => 'correct-password',
        ];

        $this->actingAs($this->admin)->post('/admin/integrations/grants', [...$payload, 'mode' => 'live'])
            ->assertSessionHasErrors('confirm_live');
        $this->assertSame(0, DB::table('invoicing_api_grants')->count());

        $this->actingAs($this->admin)->post('/admin/integrations/grants', $payload);
        $this->assertSame('sandbox', DB::table('invoicing_api_grants')->value('mode'));

        $grantId = (int) DB::table('invoicing_api_grants')->value('id');
        $this->actingAs($this->admin)->post('/admin/integrations/grants/'.$grantId.'/revoke', [
            'reason' => 'Switching to live',
            'password' => 'correct-password',
        ]);
        $this->actingAs($this->admin)->post('/admin/integrations/grants', [...$payload, 'mode' => 'live', 'confirm_live' => true]);

        $this->assertSame('live', DB::table('invoicing_api_grants')->value('mode'));
        $this->assertSame(
            'live',
            json_decode((string) DB::table('core_audit_logs')->where('action', 'invoicing.private_api.grant.created')->latest('id')->value('context'), true)['mode'],
        );
    }

    public function test_an_ineligible_user_is_refused_with_the_reasons(): void
    {
        [$tenantId] = $this->tenantWithMember(SystemRole::Manager);
        [, $cashier] = $this->tenantWithMember(SystemRole::Cashier);

        $this->actingAs($this->admin)->post('/admin/integrations/grants', [
            'user_id' => $cashier->id,
            'tenant_id' => $tenantId,
            'scopes' => PrivateApiScope::defaults(),
            'expires_in_days' => 30,
            'daily_issue_limit' => 100,
            'reason' => 'Shop integration',
            'password' => 'correct-password',
        ])->assertSessionHasErrors('user_id');

        $this->assertSame(0, DB::table('invoicing_api_grants')->count());
    }

    public function test_the_raw_token_is_in_the_creation_response_only_and_never_in_the_page_props(): void
    {
        $access = $this->serviceAccess();
        $grantId = $access['grant']->id;
        $payload = [
            'name' => 'Webshop',
            'client_key' => 'webshop',
            'scopes' => [PrivateApiScope::InvoicesCreate->value],
            'ip_allowlist' => '127.0.0.0/8, 192.0.2.5',
            'expires_in_days' => 30,
            'password' => 'correct-password',
        ];

        $this->actingAs($this->admin)->postJson("/admin/integrations/grants/{$grantId}/tokens", [...$payload, 'password' => 'bad'])->assertUnprocessable();

        $created = $this->actingAs($this->admin)->postJson("/admin/integrations/grants/{$grantId}/tokens", $payload);
        $created->assertCreated();
        $created->assertHeader('Cache-Control');
        $this->assertStringContainsString('no-store', (string) $created->headers->get('Cache-Control'));
        $raw = (string) $created->json('token');
        $this->assertMatchesRegularExpression('/^vdl_[a-f0-9]{12}\.[A-Za-z0-9_-]{43}$/', $raw);
        $this->getJson(self::API.'/self', $this->bearer($raw))->assertOk();
        $this->assertSame(['127.0.0.0/8', '192.0.2.5'], json_decode((string) DB::table('invoicing_api_tokens')->where('key_id', $created->json('key_id'))->value('ip_allowlist'), true));

        $page = $this->actingAs($this->admin)->get("/admin/integrations/grants/{$grantId}");
        $page->assertOk()->assertInertia(fn (AssertableInertia $inertia): AssertableInertia => $inertia
            ->component('admin/integrations/Show')
            ->has('grant.tokens', 2));
        $this->assertStringNotContainsString(explode('.', $raw)[1], (string) $page->getContent());
    }

    public function test_rotating_returns_a_new_token_once_and_revoking_needs_a_reason_and_the_password(): void
    {
        $access = $this->serviceAccess();
        $tokenId = $access['issued']->token->id;

        $this->actingAs($this->admin)->postJson("/admin/integrations/tokens/{$tokenId}/rotate", ['password' => 'nope'])->assertUnprocessable();
        $rotated = $this->actingAs($this->admin)->postJson("/admin/integrations/tokens/{$tokenId}/rotate", ['password' => 'correct-password']);
        $rotated->assertCreated();
        $this->assertNotSame($access['raw'], $rotated->json('token'));

        $this->actingAs($this->admin)->post("/admin/integrations/tokens/{$tokenId}/revoke", ['password' => 'correct-password'])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post("/admin/integrations/tokens/{$tokenId}/revoke", ['reason' => 'leaked', 'password' => 'correct-password'])->assertRedirect();

        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertNotFound();
    }

    public function test_revoking_a_grant_hides_the_api_from_its_tokens(): void
    {
        $access = $this->serviceAccess();

        $this->actingAs($this->admin)->post("/admin/integrations/grants/{$access['grant']->id}/revoke", ['reason' => 'offboarding', 'password' => 'correct-password'])->assertRedirect();

        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertNotFound();
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing.private_api.grant.revoked')->count());
    }

    public function test_the_grant_page_lists_the_call_log_without_bodies(): void
    {
        $access = $this->serviceAccess();
        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertOk();

        $this->actingAs($this->admin)->get("/admin/integrations/grants/{$access['grant']->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('calls', 1));
    }
}
