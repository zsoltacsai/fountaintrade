<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\PrivateApi;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Invoicing\Models\PrivateApiGrant;
use FountainTrade\Invoicing\Models\PrivateApiToken;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithPrivateApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class PrivateApiConcealmentTest extends TestCase
{
    use InteractsWithPrivateApi;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.debug' => false]);
        $this->enablePrivateApi();
    }

    public function test_every_unauthenticated_call_gets_the_same_404_as_an_unknown_route(): void
    {
        [, $member] = $this->tenantWithMember(SystemRole::Owner);
        $unknown = $this->getJson('/api/not-here/invoices');
        $unknown->assertNotFound();

        foreach (['get', 'post', 'put', 'patch', 'delete', 'options'] as $method) {
            foreach (['/invoices', '/invoices/1', '/invoices/1/issue', '/self', '/nothing/here', ''] as $path) {
                $response = $this->actingAs($member)->json(strtoupper($method), self::API.$path);
                $response->assertNotFound();
                $this->assertSame(
                    str_replace('api/not-here/invoices', 'X', (string) $unknown->getContent()),
                    str_replace(ltrim(self::API.$path, '/'), 'X', (string) $response->getContent()),
                    "{$method} {$path}",
                );
                $this->assertFalse($response->headers->has('Set-Cookie'), "{$method} {$path} sets a cookie");
                $this->assertFalse($response->headers->has('Access-Control-Allow-Origin'));
                $this->assertFalse($response->headers->has('X-Request-Id'));
                $this->assertSame($this->headerNames($unknown), $this->headerNames($response), "{$method} {$path} headers");
            }
        }
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return list<string>
     */
    private function headerNames(TestResponse $response): array
    {
        $names = array_map('strtolower', array_keys($response->headers->all()));
        $names = array_values(array_diff($names, ['date']));
        sort($names);

        return $names;
    }

    public function test_a_preflight_request_is_not_answered(): void
    {
        $response = $this->call('OPTIONS', self::API.'/invoices', [], [], [], [
            'HTTP_ORIGIN' => 'https://example.test',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);

        $response->assertNotFound();
        $this->assertFalse($response->headers->has('Access-Control-Allow-Origin'));
    }

    public function test_a_wrong_method_is_a_404_without_a_token_and_the_session_cookie_does_not_authenticate(): void
    {
        $access = $this->serviceAccess();

        $this->actingAs($access['user'])->deleteJson(self::API.'/invoices')->assertNotFound();
        $this->withSession(['login' => 1])->getJson(self::API.'/self')->assertNotFound();
    }

    public function test_the_platform_flag_off_hides_even_a_valid_token(): void
    {
        $access = $this->serviceAccess();
        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertOk();

        $this->disableFeature('invoicing.private-api');

        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertNotFound();
    }

    public function test_the_flag_is_only_read_on_the_platform_scope(): void
    {
        $this->disableFeature('invoicing.private-api');
        $access = $this->serviceAccess();
        $this->enableFeature('invoicing.private-api', FeatureScope::tenant((string) $access['tenantId']));
        $this->enableFeature('invoicing.private-api', FeatureScope::user((string) $access['user']->id));

        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertNotFound();
    }

    public function test_every_kind_of_invalid_credential_gets_the_same_404(): void
    {
        $access = $this->serviceAccess();
        $valid = $access['raw'];
        [$prefixAndKey] = explode('.', $valid);
        $cases = [
            'no header' => [],
            'wrong scheme' => ['Authorization' => 'Basic '.$valid],
            'garbage' => ['Authorization' => 'Bearer nonsense'],
            'unknown key' => ['Authorization' => 'Bearer vdl_000000000000.'.str_repeat('A', 43)],
            'wrong secret' => ['Authorization' => 'Bearer '.$prefixAndKey.'.'.str_repeat('B', 43)],
            'short secret' => ['Authorization' => 'Bearer '.$prefixAndKey.'.abc'],
        ];

        foreach ($cases as $name => $headers) {
            $response = $this->getJson(self::API.'/self', $headers);
            $response->assertNotFound();
            $this->assertStringNotContainsString('error', (string) $response->getContent(), $name);
        }
    }

    public function test_expired_revoked_and_inactive_states_are_all_404(): void
    {
        $expiredToken = $this->serviceAccess(clientKey: 'a-client');
        PrivateApiToken::query()->whereKey($expiredToken['issued']->token->id)->update(['expires_at' => CarbonImmutable::now()->subMinute()]);

        $revokedToken = $this->serviceAccess(clientKey: 'b-client');
        $this->access()->revokeToken($revokedToken['issued']->token->id, $this->administrator()->id, 'test');

        $revokedGrant = $this->serviceAccess(clientKey: 'c-client');
        $this->access()->revokeGrant($revokedGrant['grant']->id, $this->administrator()->id, 'test');

        $expiredGrant = $this->serviceAccess(clientKey: 'd-client');
        PrivateApiGrant::query()->whereKey($expiredGrant['grant']->id)->update(['expires_at' => CarbonImmutable::now()->subMinute()]);

        $suspendedTenant = $this->serviceAccess(clientKey: 'e-client');
        DB::table('tenants')->where('id', $suspendedTenant['tenantId'])->update(['status' => 'suspended']);

        $suspendedMember = $this->serviceAccess(clientKey: 'f-client');
        DB::table('core_tenant_user')->where('tenant_id', $suspendedMember['tenantId'])->update(['status' => 'suspended']);

        $unverified = $this->serviceAccess(clientKey: 'g-client');
        $unverified['user']->forceFill(['email_verified_at' => null])->save();

        foreach (['expiredToken', 'revokedToken', 'revokedGrant', 'expiredGrant', 'suspendedTenant', 'suspendedMember', 'unverified'] as $name) {
            RateLimiter::clear('private-api-miss:127.0.0.1');
            $this->getJson(self::API.'/self', $this->bearer(${$name}['raw']))->assertNotFound();
        }
    }

    public function test_a_lost_permission_makes_the_token_disappear(): void
    {
        $access = $this->serviceAccess();
        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertOk();

        DB::table('core_model_has_roles')
            ->where('model_id', $access['user']->id)
            ->where('tenant_id', $access['tenantId'])
            ->delete();

        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertNotFound();
    }

    public function test_the_ip_allowlist_limits_the_caller(): void
    {
        $allowed = $this->serviceAccess(ipAllowlist: ['127.0.0.0/8'], clientKey: 'ip-ok');
        $denied = $this->serviceAccess(ipAllowlist: ['203.0.113.7'], clientKey: 'ip-no');

        $this->getJson(self::API.'/self', $this->bearer($allowed['raw']))->assertOk();
        $this->getJson(self::API.'/self', $this->bearer($denied['raw']))->assertNotFound();
    }

    public function test_a_flood_of_bad_tokens_never_turns_into_a_429(): void
    {
        $access = $this->serviceAccess();

        for ($attempt = 0; $attempt < 45; $attempt++) {
            $this->getJson(self::API.'/self', ['Authorization' => 'Bearer vdl_aaaaaaaaaaaa.'.str_repeat('C', 43)])->assertNotFound();
        }

        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertNotFound();
        RateLimiter::clear('private-api-miss:127.0.0.1');
        $this->getJson(self::API.'/self', $this->bearer($access['raw']))->assertOk();
    }
}
