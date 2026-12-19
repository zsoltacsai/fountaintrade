<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavSoftwareIdentifier;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\InvoicingHu\Keys\NavKeyManager;
use FountainTrade\InvoicingHu\Keys\NavKeyRefused;
use FountainTrade\InvoicingHu\Models\NavPendingCredential;
use FountainTrade\InvoicingHu\Nav\NavCallOutcome;
use FountainTrade\InvoicingHu\Nav\NavClient;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesNavKeys;
use FountainTrade\InvoicingHu\Tests\Fakes\FakeNavOnlineInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class NavKeyManagerTest extends TestCase
{
    use PreparesNavKeys;
    use RefreshDatabase;

    public function test_a_verified_submission_replaces_the_active_credentials_and_clears_the_pending_ones(): void
    {
        [$tenantId, $owner] = $this->navTenant();
        $fake = $this->fakeNav();

        $attempt = $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', '203.0.113.5', 'phpunit');

        $this->assertTrue($attempt->activated);
        $this->assertSame(NavCallOutcome::Ok, $attempt->outcome);
        $directory = $this->app->make(NavTechnicalUserSettingsDirectory::class);
        $credentials = $directory->credentials(NavEnvironment::Test);
        $this->assertNotNull($credentials);
        $this->assertSame('techuser', $credentials->secret('login'));
        $this->assertSame($this->navAccount['signing_key'], $credentials->secret('signing_key'));
        $this->assertNotNull($directory->rotation(NavEnvironment::Test)?->verifiedAt);
        $this->assertNull($directory->credentials(NavEnvironment::Production));
        $this->assertSame(0, DB::table('invoicinghu_nav_pending_credentials')->count());
        $this->assertCount(1, $fake->requests);
        $this->assertSame(FakeNavOnlineInvoice::TEST_HOST, $fake->requests[0]['host']);
        $audit = (string) DB::table('core_audit_logs')->where('action', 'invoicing-hu.nav-keys.activated')->where('tenant_id', $tenantId)->value('context');
        $this->assertSame(['environment' => 'test'], json_decode($audit, true));
    }

    public function test_a_failed_verification_leaves_the_active_credentials_untouched_and_keeps_the_pending_ones(): void
    {
        [, $owner] = $this->navTenant();
        $this->fakeNav();
        $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null);
        $directory = $this->app->make(NavTechnicalUserSettingsDirectory::class);
        $rotation = $directory->rotation(NavEnvironment::Test);

        $attempt = $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(['signing_key' => 'a-different-signing-key-1234']), 'password', null, null);

        $this->assertFalse($attempt->activated);
        $this->assertSame(NavCallOutcome::Halted, $attempt->outcome);
        $this->assertSame('INVALID_REQUEST_SIGNATURE', $attempt->code);
        $this->assertSame($this->navAccount['signing_key'], $directory->credentials(NavEnvironment::Test)?->secret('signing_key'));
        $this->assertEquals($rotation, $directory->rotation(NavEnvironment::Test));
        $status = $this->manager()->status($owner)['test'];
        $this->assertTrue($status->pending);
        $this->assertSame('INVALID_REQUEST_SIGNATURE', $status->lastAttemptCode);
        $audit = (string) DB::table('core_audit_logs')->where('action', 'invoicing-hu.nav-keys.verification_failed')->value('context');
        $this->assertStringNotContainsString('a-different-signing-key-1234', $audit);
        $this->assertStringNotContainsString($this->navAccount['password'], $audit);
    }

    public function test_the_pending_credentials_are_stored_encrypted(): void
    {
        [, $owner] = $this->navTenant();
        $fake = $this->fakeNav();
        $fake->unreachable = true;

        $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null);

        $stored = (string) DB::table('invoicinghu_nav_pending_credentials')->value('credentials');
        foreach ([$this->navAccount['password'], $this->navAccount['signing_key'], $this->navAccount['exchange_key'], 'techuser'] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
        }
        $this->assertStringNotContainsString($this->navAccount['signing_key'], (string) NavPendingCredential::query()->firstOrFail()->toJson());
    }

    public function test_an_unreachable_nav_can_be_retried_from_the_pending_credentials(): void
    {
        [, $owner] = $this->navTenant();
        $fake = $this->fakeNav();
        $fake->unreachable = true;

        $first = $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null);
        $this->assertSame(NavCallOutcome::RetryLater, $first->outcome);

        $fake->unreachable = false;
        $second = $this->manager()->verifyPending($owner, NavEnvironment::Test, 'password', null, null);

        $this->assertTrue($second->activated);
        $this->assertFalse($this->manager()->status($owner)['test']->pending);
    }

    public function test_the_pending_credentials_can_be_discarded(): void
    {
        [, $owner] = $this->navTenant();
        $fake = $this->fakeNav();
        $fake->forcedError = 'MAINTENANCE_MODE';
        $fake->forcedStatus = 503;
        $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null);

        $this->manager()->discardPending($owner, NavEnvironment::Test, 'password', null, null);

        $this->assertSame(0, DB::table('invoicinghu_nav_pending_credentials')->count());
        $this->assertNull($this->app->make(NavTechnicalUserSettingsDirectory::class)->credentials(NavEnvironment::Test));
    }

    public function test_a_submission_replaced_during_verification_never_activates_the_stale_credentials(): void
    {
        [$tenantId, $owner] = $this->navTenant();
        $fake = $this->fakeNav();
        $fake->beforeResponse = static function () use ($tenantId): void {
            DB::table('invoicinghu_nav_pending_credentials')->where('tenant_id', $tenantId)->increment('revision');
        };

        $attempt = $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null);

        $this->assertFalse($attempt->activated);
        $this->assertSame('SUPERSEDED', $attempt->code);
        $this->assertNull($this->app->make(NavTechnicalUserSettingsDirectory::class)->credentials(NavEnvironment::Test));
    }

    public function test_pending_credentials_expire_after_a_day(): void
    {
        [$tenantId, $owner] = $this->navTenant();
        $fake = $this->fakeNav();
        $fake->unreachable = true;
        $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null);
        DB::table('invoicinghu_nav_pending_credentials')->where('tenant_id', $tenantId)->update(['updated_at' => now()->subHours(25)]);

        $this->assertFalse($this->manager()->status($owner)['test']->pending);
        $this->assertSame(0, DB::table('invoicinghu_nav_pending_credentials')->count());
    }

    public function test_production_credentials_are_verified_against_the_production_host_when_the_switch_is_on(): void
    {
        config(['invoicing-hu.nav.production_enabled' => true, 'invoicing.nav.software.id' => 'VENDOLUM-INV-00001']);
        [$tenantId, $owner] = $this->navTenant();
        $this->approveProduction($tenantId, $owner->id);
        $fake = $this->fakeNav();

        $attempt = $this->manager()->submit($owner, NavEnvironment::Production, $this->navValues(), 'password', null, null);

        $this->assertTrue($attempt->activated);
        $this->assertSame(FakeNavOnlineInvoice::PRODUCTION_HOST, $fake->requests[0]['host']);
        $this->assertNull($this->app->make(NavTechnicalUserSettingsDirectory::class)->credentials(NavEnvironment::Test));
        $this->assertTrue($this->manager()->status($owner)['production']->configured);
    }

    public function test_another_tenant_can_neither_see_verify_nor_discard_the_pending_credentials(): void
    {
        [$tenantA, $ownerA] = $this->navTenant();
        $fake = $this->fakeNav();
        $fake->unreachable = true;
        $this->manager()->submit($ownerA, NavEnvironment::Test, $this->navValues(), 'password', null, null);
        [$tenantB, $ownerB] = $this->navTenant();
        $this->switchTenant($tenantB);
        $fake->unreachable = false;

        $this->assertFalse($this->manager()->status($ownerB)['test']->pending);
        $this->assertRefused(NavKeyRefused::NOTHING_PENDING, fn () => $this->manager()->verifyPending($ownerB, NavEnvironment::Test, 'password', null, null));
        $this->manager()->discardPending($ownerB, NavEnvironment::Test, 'password', null, null);

        $this->assertSame(1, DB::table('invoicinghu_nav_pending_credentials')->where('tenant_id', $tenantA)->count());
        $this->assertNull($this->app->make(NavTechnicalUserSettingsDirectory::class)->credentials(NavEnvironment::Test));
        $this->assertCount(0, $fake->requests);
    }

    /**
     * @param  array<string, mixed>  $tenant
     */
    #[DataProvider('refusedSetups')]
    public function test_every_refused_entry_condition_sends_nothing_and_stores_nothing(array $tenant, string $reason, ?string $password = 'password', ?string $environment = 'test'): void
    {
        [, $user] = $this->navTenant(...$tenant);
        $this->fakeNav();

        $this->assertRefused($reason, fn () => $this->manager()->submit($user, NavEnvironment::from((string) $environment), $this->navValues(), (string) $password, null, null));

        Http::assertNothingSent();
        $this->assertSame(0, DB::table('invoicinghu_nav_pending_credentials')->count());
        $this->assertNull($this->app->make(NavTechnicalUserSettingsDirectory::class)->credentials(NavEnvironment::Test));
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string, 2?: string|null, 3?: string|null}>
     */
    public static function refusedSetups(): iterable
    {
        yield 'feature flag off' => [['flag' => false], NavKeyRefused::UNAVAILABLE];
        yield 'no package' => [['entitled' => false], NavKeyRefused::UNAVAILABLE];
        yield 'not a hungarian seller' => [['country' => 'DE'], NavKeyRefused::UNAVAILABLE];
        yield 'read-only role' => [['role' => SystemRole::Accountant], NavKeyRefused::UNAVAILABLE];
        yield 'production switch off' => [[], NavKeyRefused::UNAVAILABLE, 'password', 'production'];
        yield 'no two-factor authentication' => [['twoFactor' => false], NavKeyRefused::TWO_FACTOR_REQUIRED];
        yield 'wrong password' => [[], NavKeyRefused::PASSWORD_INVALID, 'not-the-password'];
        yield 'empty password' => [[], NavKeyRefused::PASSWORD_INVALID, ''];
    }

    public function test_the_credentials_need_the_hungarian_module_and_not_just_the_general_invoicing_one(): void
    {
        [$tenantId, $owner] = $this->navTenant();
        $this->fakeNav();
        $entitlements = $this->app->make(Entitlements::class);
        $entitlements->disableModuleForTenant($tenantId, NavKeyManager::MODULE);
        $entitlements->forget($tenantId);

        $this->assertTrue($entitlements->hasModule('invoicing'));
        $this->assertRefused(NavKeyRefused::UNAVAILABLE, fn () => $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null));
        Http::assertNothingSent();
    }

    public function test_incomplete_or_mismatching_credentials_are_refused_before_anything_is_stored(): void
    {
        [, $owner] = $this->navTenant();
        $this->fakeNav();

        $this->assertRefused(NavKeyRefused::CREDENTIALS_INCOMPLETE, fn () => $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(['signing_key' => '']), 'password', null, null));
        $this->assertRefused(NavKeyRefused::CREDENTIALS_INCOMPLETE, fn () => $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(['exchange_key' => 'short']), 'password', null, null));
        $this->assertRefused(NavKeyRefused::CREDENTIALS_INCOMPLETE, fn () => $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(['tax_number' => '1234']), 'password', null, null));
        $this->assertRefused(NavKeyRefused::TAX_NUMBER_MISMATCH, fn () => $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(['tax_number' => '87654321']), 'password', null, null));

        Http::assertNothingSent();
        $this->assertSame(0, DB::table('invoicinghu_nav_pending_credentials')->count());
    }

    public function test_the_own_invoicer_permission_is_not_enough_to_manage_the_nav_credentials(): void
    {
        [$tenantId, $manager] = $this->navTenant(role: SystemRole::Manager);
        $this->giveTwoFactor($manager);
        $this->grantRole($tenantId, $manager, ['invoicing.own.manage']);
        $this->fakeNav();

        $this->assertRefused(NavKeyRefused::UNAVAILABLE, fn () => $this->manager()->submit($manager, NavEnvironment::Test, $this->navValues(), 'password', null, null));
        $this->assertRefused(NavKeyRefused::UNAVAILABLE, fn () => $this->manager()->status($manager));
        $this->assertRefused(NavKeyRefused::UNAVAILABLE, fn () => $this->manager()->revoke($manager, NavEnvironment::Test, 'password', null, null));

        Http::assertNothingSent();
        $this->assertSame(0, DB::table('invoicinghu_nav_pending_credentials')->count());
    }

    public function test_the_dedicated_permission_is_enough_for_a_member_who_is_not_the_owner(): void
    {
        [$tenantId, $manager] = $this->navTenant(role: SystemRole::Manager);
        $this->giveTwoFactor($manager);
        $this->grantRole($tenantId, $manager, ['invoicing.nav-credentials.manage']);
        $this->fakeNav();

        $attempt = $this->manager()->submit($manager, NavEnvironment::Test, $this->navValues(), 'password', null, null);

        $this->assertTrue($attempt->activated);
    }

    public function test_the_permission_of_another_tenant_does_not_apply(): void
    {
        [$tenantA, $ownerA] = $this->navTenant();
        [$tenantB] = $this->navTenant();
        $this->switchTenant($tenantB);
        $this->fakeNav();

        $this->assertRefused(NavKeyRefused::UNAVAILABLE, fn () => $this->manager()->submit($ownerA, NavEnvironment::Test, $this->navValues(), 'password', null, null));
        $this->assertNotSame($tenantA, $tenantB);
        Http::assertNothingSent();
    }

    public function test_revoking_removes_the_active_credentials_and_the_pending_ones_without_any_nav_call(): void
    {
        [$tenantId, $owner] = $this->navTenant();
        $fake = $this->fakeNav();
        $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null);
        $fake->unreachable = true;
        $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(['login' => 'second']), 'password', null, null);
        $requests = count($fake->requests);

        $revoked = $this->manager()->revoke($owner, NavEnvironment::Test, 'password', '203.0.113.7', 'phpunit');

        $this->assertTrue($revoked);
        $this->assertCount($requests, $fake->requests);
        $directory = $this->app->make(NavTechnicalUserSettingsDirectory::class);
        $this->assertFalse($directory->credentials(NavEnvironment::Test)?->configured() === true);
        $this->assertSame(0, DB::table('invoicinghu_nav_pending_credentials')->count());
        $status = $this->manager()->status($owner)['test'];
        $this->assertFalse($status->configured);
        $this->assertNull($status->verifiedAt);
        $audit = (string) DB::table('core_audit_logs')->where('action', 'invoicing-hu.nav-keys.revoked')->where('tenant_id', $tenantId)->value('context');
        $this->assertSame(['environment' => 'test'], json_decode($audit, true));
        $changed = (string) DB::table('core_audit_logs')->where('action', 'invoicing.nav_credentials.changed')->orderByDesc('id')->value('context');
        $this->assertStringContainsString('removed', $changed);
        foreach ([$this->navAccount['password'], $this->navAccount['signing_key'], $this->navAccount['exchange_key']] as $secret) {
            $this->assertStringNotContainsString($secret, $audit.$changed);
        }
    }

    public function test_after_a_revocation_the_client_refuses_to_call_nav(): void
    {
        [, $owner] = $this->navTenant();
        $fake = $this->fakeNav();
        $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null);
        $this->manager()->revoke($owner, NavEnvironment::Test, 'password', null, null);
        $requests = count($fake->requests);
        $credentials = $this->app->make(NavTechnicalUserSettingsDirectory::class)->credentials(NavEnvironment::Test);
        $this->assertNotNull($credentials);

        $result = $this->app->make(NavClient::class)->tokenExchange(NavEnvironment::Test, $credentials);

        $this->assertSame('CREDENTIALS_MISSING', $result->call->errorCode);
        $this->assertSame(NavCallOutcome::Halted, $result->call->outcome);
        $this->assertCount($requests, $fake->requests);
    }

    public function test_revoking_one_environment_leaves_the_other_and_other_tenants_alone(): void
    {
        config(['invoicing-hu.nav.production_enabled' => true, 'invoicing.nav.software.id' => 'VENDOLUM-INV-00001']);
        [$tenantA, $owner] = $this->navTenant();
        $this->approveProduction($tenantA, $owner->id);
        $this->fakeNav();
        $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null);
        $this->manager()->submit($owner, NavEnvironment::Production, $this->navValues(), 'password', null, null);
        [$tenantB, $ownerB] = $this->navTenant();
        $this->switchTenant($tenantB);
        $this->manager()->submit($ownerB, NavEnvironment::Test, $this->navValues(), 'password', null, null);

        $this->manager()->revoke($ownerB, NavEnvironment::Test, 'password', null, null);
        $this->assertFalse($this->manager()->status($ownerB)['test']->configured);

        $this->switchTenant((int) DB::table('core_tenant_user')->where('user_id', $owner->id)->value('tenant_id'));
        $this->assertTrue($this->manager()->status($owner)['test']->configured);
        $this->manager()->revoke($owner, NavEnvironment::Production, 'password', null, null);
        $status = $this->manager()->status($owner);
        $this->assertTrue($status['test']->configured);
        $this->assertFalse($status['production']->configured);
    }

    public function test_revoking_with_nothing_active_changes_and_audits_nothing(): void
    {
        [, $owner] = $this->navTenant();
        $this->fakeNav();

        $this->assertFalse($this->manager()->revoke($owner, NavEnvironment::Test, 'password', null, null));
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'invoicing-hu.nav-keys.revoked')->count());
    }

    public function test_every_refused_entry_condition_also_refuses_the_revocation(): void
    {
        [, $owner] = $this->navTenant();
        $this->fakeNav();
        $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null);

        $this->assertRefused(NavKeyRefused::PASSWORD_INVALID, fn () => $this->manager()->revoke($owner, NavEnvironment::Test, 'wrong', null, null));
        $this->assertTrue($this->manager()->status($owner)['test']->configured);

        [, $accountant] = $this->navTenant(role: SystemRole::Accountant);
        $this->assertRefused(NavKeyRefused::UNAVAILABLE, fn () => $this->manager()->revoke($accountant, NavEnvironment::Test, 'password', null, null));

        [, $plain] = $this->navTenant(twoFactor: false);
        $this->assertRefused(NavKeyRefused::TWO_FACTOR_REQUIRED, fn () => $this->manager()->revoke($plain, NavEnvironment::Test, 'password', null, null));
    }

    public function test_a_malformed_software_identifier_refuses_the_submission_before_anything_is_stored_or_sent(): void
    {
        config(['invoicing.nav.software.id' => 'vendolum-inv-0001']);
        [, $owner] = $this->navTenant();
        $this->fakeNav();

        $this->assertRefused(NavKeyRefused::SOFTWARE_NOT_READY, fn () => $this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null));

        Http::assertNothingSent();
        $this->assertSame(0, DB::table('invoicinghu_nav_pending_credentials')->count());
    }

    public function test_the_placeholder_software_identifier_is_refused_for_production_but_accepted_for_the_test_environment(): void
    {
        config(['invoicing-hu.nav.production_enabled' => true, 'invoicing.nav.software.id' => NavSoftwareIdentifier::PLACEHOLDER]);
        [$tenantId, $owner] = $this->navTenant();
        $this->approveProduction($tenantId, $owner->id);
        $fake = $this->fakeNav();

        $this->assertRefused(NavKeyRefused::SOFTWARE_NOT_READY, fn () => $this->manager()->submit($owner, NavEnvironment::Production, $this->navValues(), 'password', null, null));
        $this->assertSame([], $fake->requests);
        $this->assertSame(0, DB::table('invoicinghu_nav_pending_credentials')->count());

        $this->assertTrue($this->manager()->submit($owner, NavEnvironment::Test, $this->navValues(), 'password', null, null)->activated);
    }

    public function test_the_status_is_refused_for_a_tenant_without_the_flag(): void
    {
        [, $owner] = $this->navTenant(flag: false);

        $this->assertRefused(NavKeyRefused::UNAVAILABLE, fn () => $this->manager()->status($owner));
    }

    private function assertRefused(string $reason, callable $call): void
    {
        try {
            $call();
            $this->fail('The call must be refused with '.$reason.'.');
        } catch (NavKeyRefused $refused) {
            $this->assertSame($reason, $refused->reason);

            foreach ([$this->navAccount['password'], $this->navAccount['signing_key'], $this->navAccount['exchange_key']] as $secret) {
                $this->assertStringNotContainsString($secret, $refused->getMessage());
            }
        }
    }
}
