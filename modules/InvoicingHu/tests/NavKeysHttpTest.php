<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesNavKeys;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class NavKeysHttpTest extends TestCase
{
    use PreparesNavKeys;
    use RefreshDatabase;

    /**
     * @var array<int, array{message: string, context: array<string, mixed>}>
     */
    private array $logged = [];

    public function test_the_page_state_and_the_submission_never_expose_a_secret(): void
    {
        [, $owner] = $this->navTenant();
        $this->fakeNav();
        $this->captureLogs();

        $response = $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.submit', 'test'), $this->payload());

        $response->assertOk()->assertJsonPath('attempt.activated', true)->assertJsonPath('environments.test.configured', true);
        $show = $this->actingAs($owner)->getJson(route('invoicing.hu.nav-keys.show'));
        $show->assertOk()->assertJsonPath('environments.test.configured', true)->assertJsonPath('environments.production.available', false);

        $this->assertNoSecret((string) $response->getContent(), (string) $show->getContent(), (string) json_encode($this->logged));
    }

    public function test_a_failed_verification_reports_only_the_code_and_logs_no_secret(): void
    {
        [, $owner] = $this->navTenant();
        $fake = $this->fakeNav();
        $fake->unreachable = true;
        $this->captureLogs();

        $response = $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.submit', 'test'), $this->payload());

        $response->assertOk()->assertJsonPath('attempt.activated', false)->assertJsonPath('attempt.code', 'UNREACHABLE')->assertJsonPath('environments.test.pending', true);
        $this->assertNoSecret((string) $response->getContent(), (string) json_encode($this->logged));
        $this->assertNull($this->app->make(NavTechnicalUserSettingsDirectory::class)->credentials(NavEnvironment::Test));
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_a_validation_failure_does_not_flash_the_secrets_into_the_session(): void
    {
        [, $owner] = $this->navTenant();
        $this->fakeNav();

        $this->actingAs($owner)->post(route('invoicing.hu.nav-keys.submit', 'test'), $this->payload(['tax_number' => 'abc']))->assertSessionHasErrors('tax_number');

        $flashed = (array) session()->get('_old_input', []);
        foreach (['password', 'signing_key', 'exchange_key', 'current_password'] as $field) {
            $this->assertArrayNotHasKey($field, $flashed);
        }
        Http::assertNothingSent();
    }

    public function test_guests_and_tenants_without_the_flag_get_nothing(): void
    {
        [, $owner] = $this->navTenant(flag: false);
        $this->fakeNav();

        $this->getJson(route('invoicing.hu.nav-keys.show'))->assertNotFound();
        $this->actingAs($owner)->getJson(route('invoicing.hu.nav-keys.show'))->assertNotFound();
        $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.submit', 'test'), $this->payload())->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_a_member_without_the_permission_or_a_non_hungarian_seller_is_forbidden_uniformly(): void
    {
        [, $accountant] = $this->navTenant(role: SystemRole::Accountant);
        $this->fakeNav();

        $first = $this->actingAs($accountant)->postJson(route('invoicing.hu.nav-keys.submit', 'test'), $this->payload());
        $this->actingAs($accountant)->getJson(route('invoicing.hu.nav-keys.show'))->assertForbidden();

        [, $foreign] = $this->navTenant(country: 'DE');
        $second = $this->actingAs($foreign)->postJson(route('invoicing.hu.nav-keys.submit', 'test'), $this->payload());

        $first->assertForbidden();
        $second->assertForbidden();
        $this->assertSame($first->json('message'), $second->json('message'));
        Http::assertNothingSent();
    }

    public function test_the_production_environment_is_forbidden_until_the_platform_switch_is_on(): void
    {
        [, $owner] = $this->navTenant();
        $this->fakeNav();

        $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.submit', 'production'), $this->payload())->assertForbidden();
        $this->actingAs($owner)->getJson(route('invoicing.hu.nav-keys.show'))->assertJsonPath('environments.production.available', false);
        Http::assertNothingSent();
    }

    public function test_the_own_invoicer_permission_alone_does_not_open_the_nav_key_routes(): void
    {
        [$tenantId, $manager] = $this->navTenant(role: SystemRole::Manager);
        $this->giveTwoFactor($manager);
        $this->grantRole($tenantId, $manager, ['invoicing.own.manage']);
        $this->fakeNav();

        $this->actingAs($manager)->getJson(route('invoicing.hu.nav-keys.show'))->assertForbidden();
        $this->actingAs($manager)->postJson(route('invoicing.hu.nav-keys.submit', 'test'), $this->payload())->assertForbidden();
        $this->actingAs($manager)->postJson(route('invoicing.hu.nav-keys.revoke', 'test'), ['current_password' => 'password'])->assertForbidden();

        $this->grantRole($tenantId, $manager, ['invoicing.nav-credentials.manage']);
        $this->actingAs($manager)->getJson(route('invoicing.hu.nav-keys.show'))->assertOk();
        Http::assertNothingSent();
    }

    public function test_the_active_credentials_can_be_revoked_over_http_and_only_with_the_password(): void
    {
        [, $owner] = $this->navTenant();
        $this->fakeNav();
        $this->captureLogs();
        $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.submit', 'test'), $this->payload())->assertOk();

        $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.revoke', 'test'), ['current_password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->actingAs($owner)->getJson(route('invoicing.hu.nav-keys.show'))->assertJsonPath('environments.test.configured', true);

        $response = $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.revoke', 'test'), ['current_password' => 'password']);

        $response->assertOk()->assertJsonPath('environments.test.configured', false)->assertJsonPath('environments.test.verified_at', null);
        $this->assertNoSecret((string) $response->getContent(), (string) json_encode($this->logged));
    }

    public function test_an_unknown_environment_does_not_resolve(): void
    {
        [, $owner] = $this->navTenant();

        $this->actingAs($owner)->postJson('/app/invoicing/hu/nav-keys/staging', $this->payload())->assertNotFound();
    }

    public function test_the_password_and_two_factor_requirements_are_reported_as_field_errors(): void
    {
        [, $owner] = $this->navTenant();
        $this->fakeNav();
        $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.submit', 'test'), $this->payload(['current_password' => 'wrong']))
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');

        [, $plain] = $this->navTenant(twoFactor: false);
        $this->actingAs($plain)->postJson(route('invoicing.hu.nav-keys.submit', 'test'), $this->payload())
            ->assertForbidden();
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('invoicing_hu_nav_pending_credentials')->count());
    }

    public function test_the_submission_is_rate_limited(): void
    {
        [, $owner] = $this->navTenant();
        $this->fakeNav();

        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.discard', 'test'), ['current_password' => 'wrong'])->assertUnprocessable();
        }

        $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.discard', 'test'), ['current_password' => 'wrong'])->assertTooManyRequests();
    }

    public function test_verifying_and_discarding_pending_credentials_work_over_http_and_stay_inside_the_tenant(): void
    {
        [$tenantId, $owner] = $this->navTenant();
        $fake = $this->fakeNav();
        $fake->unreachable = true;
        $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.submit', 'test'), $this->payload())->assertOk();
        [, $stranger] = $this->navTenant();

        $this->actingAs($stranger)->postJson(route('invoicing.hu.nav-keys.verify', 'test'), ['current_password' => 'password'])->assertUnprocessable();
        $this->assertSame(1, DB::table('invoicing_hu_nav_pending_credentials')->count());

        $this->actAsTenant($tenantId);
        $this->actingAs($owner)->postJson(route('invoicing.hu.nav-keys.discard', 'test'), ['current_password' => 'password'])->assertOk();
        $this->assertSame(0, DB::table('invoicing_hu_nav_pending_credentials')->count());
    }

    /**
     * @param  array<string, string>  $override
     * @return array<string, string>
     */
    private function payload(array $override = []): array
    {
        return [...$this->navValues(), 'current_password' => 'password', ...$override];
    }

    private function captureLogs(): void
    {
        Event::listen(MessageLogged::class, function (MessageLogged $event): void {
            $this->logged[] = ['message' => $event->message, 'context' => $event->context];
        });
    }

    private function assertNoSecret(string ...$outputs): void
    {
        foreach ($outputs as $output) {
            foreach ([$this->navAccount['password'], $this->navAccount['signing_key'], $this->navAccount['exchange_key'], FakeNavOnlineInvoice::TOKEN] as $secret) {
                $this->assertStringNotContainsString($secret, $output);
            }
        }
    }
}
