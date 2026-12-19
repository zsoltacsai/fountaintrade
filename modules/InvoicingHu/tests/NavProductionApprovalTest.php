<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Features\FeatureChangeOrigin;
use FountainTrade\Core\Contracts\Features\FeatureChangeRefused;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Features\ManagesFeatureFlags;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\InvoicingHu\Keys\NavKeyRefused;
use FountainTrade\InvoicingHu\Keys\NavProductionApprovals;
use FountainTrade\InvoicingHu\Lifecycle\NavProductionApprovalPurger;
use FountainTrade\InvoicingHu\Models\NavTransaction;
use FountainTrade\InvoicingHu\Reporting\NavReportingEnvironment;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesNavKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class NavProductionApprovalTest extends TestCase
{
    use PreparesNavKeys;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['invoicing-hu.nav.production_enabled' => true, 'invoicing.nav.software.id' => 'VENDOLUM-INV-00001']);
    }

    public function test_the_owner_approves_production_use_by_typing_the_tax_number_and_it_is_audited(): void
    {
        [$tenantId, $owner] = $this->navTenant();

        $this->approvals()->approve($owner, '12345678-2-06', 'password', '203.0.113.5', 'phpunit');

        $this->assertTrue($this->approvals()->isApproved($tenantId));
        $status = $this->approvals()->status($owner);
        $this->assertTrue($status->approved);
        $this->assertNotNull($status->approvedAt);
        $audit = DB::table('core_audit_logs')->where('action', 'invoicing-hu.nav-production.approved')->where('tenant_id', $tenantId)->first();
        $this->assertNotNull($audit);
        $this->assertSame($owner->id, (int) $audit->actor_id);
        $this->assertSame(['environment' => 'production', 'confirmed_with' => 'tax_number'], json_decode((string) $audit->context, true));
        $this->assertStringNotContainsString('12345678', (string) $audit->context);
    }

    public function test_the_exact_legal_name_confirms_too_and_a_repeated_approval_is_not_audited_twice(): void
    {
        [$tenantId, $owner] = $this->navTenant();

        $this->approvals()->approve($owner, 'invoice store ltd.', 'password', null, null);
        $this->approvals()->approve($owner, 'Invoice Store Ltd.', 'password', null, null);

        $this->assertTrue($this->approvals()->isApproved($tenantId));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-hu.nav-production.approved')->count());
        $this->assertSame('legal_name', DB::table('invoicinghu_nav_production_approvals')->where('tenant_id', $tenantId)->value('confirmed_with'));
    }

    /**
     * @param  array<string, mixed>  $setup
     */
    #[DataProvider('refusedApprovals')]
    public function test_an_approval_without_every_precondition_is_refused_and_stores_nothing(array $setup, string $reason, string $confirmation = '12345678-2-06', string $password = 'password', bool $switchOn = true): void
    {
        config(['invoicing-hu.nav.production_enabled' => $switchOn]);
        [$tenantId, $user] = $this->navTenant(
            flag: $setup['flag'] ?? true,
            entitled: $setup['entitled'] ?? true,
            country: $setup['country'] ?? 'HU',
            role: $setup['role'] ?? SystemRole::Owner,
            twoFactor: $setup['twoFactor'] ?? true,
        );

        $this->assertRefused($reason, fn () => $this->approvals()->approve($user, $confirmation, $password, null, null));

        $this->assertFalse($this->approvals()->isApproved($tenantId));
        $this->assertSame(0, DB::table('invoicinghu_nav_production_approvals')->count());
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'like', 'invoicing-hu.nav-production.%')->count());
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string, 2?: string, 3?: string, 4?: bool}>
     */
    public static function refusedApprovals(): iterable
    {
        yield 'wrong typed text' => [[], NavKeyRefused::CONFIRMATION_MISMATCH, '99999999-2-06'];
        yield 'empty typed text' => [[], NavKeyRefused::CONFIRMATION_MISMATCH, '  '];
        yield 'the tax number base only' => [[], NavKeyRefused::CONFIRMATION_MISMATCH, '12345678'];
        yield 'wrong password' => [[], NavKeyRefused::PASSWORD_INVALID, '12345678-2-06', 'wrong'];
        yield 'no two-factor authentication' => [['twoFactor' => false], NavKeyRefused::TWO_FACTOR_REQUIRED];
        yield 'platform switch off' => [[], NavKeyRefused::UNAVAILABLE, '12345678-2-06', 'password', false];
        yield 'feature flag off' => [['flag' => false], NavKeyRefused::UNAVAILABLE];
        yield 'no package' => [['entitled' => false], NavKeyRefused::UNAVAILABLE];
        yield 'not a hungarian seller' => [['country' => 'DE'], NavKeyRefused::UNAVAILABLE];
        yield 'accountant role' => [['role' => SystemRole::Accountant], NavKeyRefused::UNAVAILABLE];
        yield 'manager role' => [['role' => SystemRole::Manager], NavKeyRefused::UNAVAILABLE];
    }

    public function test_the_production_environment_is_selectable_only_after_the_approval(): void
    {
        [$tenantId, $owner] = $this->navTenant();
        $this->fakeNav();

        $this->assertFalse($this->manager()->status($owner)['production']->available);
        $this->assertRefusedKeys(fn () => $this->manager()->submit($owner, NavEnvironment::Production, $this->navValues(), 'password', null, null));

        $this->approvals()->approve($owner, '12345678-2-06', 'password', null, null);

        $this->assertTrue($this->manager()->status($owner)['production']->available);
        $this->assertTrue($this->manager()->submit($owner, NavEnvironment::Production, $this->navValues(), 'password', null, null)->activated);
        $this->assertSame($tenantId, (int) DB::table('invoicinghu_nav_production_approvals')->value('tenant_id'));
    }

    public function test_reporting_uses_the_production_host_only_with_the_switch_the_flag_and_the_approval(): void
    {
        [$tenantId, $owner] = $this->navTenant();
        $this->enableFeature(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::tenant($tenantId));
        $environments = fn (): NavEnvironment => $this->app->make(NavReportingEnvironment::class)->for($tenantId);

        $this->assertSame(NavEnvironment::Test, $environments());

        $this->approvals()->approve($owner, '12345678-2-06', 'password', null, null);
        $this->assertSame(NavEnvironment::Production, $environments());

        config(['invoicing-hu.nav.production_enabled' => false]);
        $this->assertSame(NavEnvironment::Test, $environments());
    }

    public function test_an_approval_never_leaks_to_another_tenant(): void
    {
        [$tenantA, $ownerA] = $this->navTenant();
        $this->enableFeature(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::tenant($tenantA));
        $this->approvals()->approve($ownerA, '12345678-2-06', 'password', null, null);

        [$tenantB, $ownerB] = $this->navTenant();
        $this->switchTenant($tenantB);
        $this->enableFeature(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::tenant($tenantB));
        DB::table('core_tenant_profiles')->where('tenant_id', $tenantB)->update(['tax_number' => '87654321-2-06', 'legal_name' => 'Other Ltd.']);

        $this->assertFalse($this->approvals()->isApproved($tenantB));
        $this->assertFalse($this->approvals()->status($ownerB)->approved);
        $this->assertSame(NavEnvironment::Test, $this->app->make(NavReportingEnvironment::class)->for($tenantB));
        $this->assertFalse($this->manager()->status($ownerB)['production']->available);
        $this->assertRefused(NavKeyRefused::CONFIRMATION_MISMATCH, fn () => $this->approvals()->approve($ownerB, '12345678-2-06', 'password', null, null));
        $this->assertRefused(NavKeyRefused::CONFIRMATION_MISMATCH, fn () => $this->approvals()->approve($ownerB, 'Invoice Store Ltd.', 'password', null, null));

        $this->approvals()->revoke($ownerB, 'password', null, null);
        $this->assertTrue($this->approvals()->isApproved($tenantA));
        $this->assertSame(0, DB::table('core_audit_logs')->where('tenant_id', $tenantB)->where('action', 'like', 'invoicing-hu.nav-production.%')->count());
    }

    public function test_the_approval_can_be_withdrawn_when_nothing_production_is_open(): void
    {
        [$tenantId, $owner] = $this->navTenant();
        $this->approvals()->approve($owner, '12345678-2-06', 'password', null, null);

        $this->approvals()->revoke($owner, 'password', '203.0.113.5', 'phpunit');

        $this->assertFalse($this->approvals()->isApproved($tenantId));
        $this->assertFalse($this->manager()->status($owner)['production']->available);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'invoicing-hu.nav-production.revoked')->where('tenant_id', $tenantId)->count());

        $this->approvals()->approve($owner, '12345678-2-06', 'password', null, null);
        $this->assertTrue($this->approvals()->isApproved($tenantId));
        $this->assertSame(1, DB::table('invoicinghu_nav_production_approvals')->count());
    }

    public function test_the_approval_cannot_be_withdrawn_while_a_production_transaction_is_open(): void
    {
        [$tenantId, $owner] = $this->navTenant();
        $this->approvals()->approve($owner, '12345678-2-06', 'password', null, null);
        $this->insertTransaction($tenantId, 'production', NavTransaction::SENT);

        $this->assertRefused(NavKeyRefused::PRODUCTION_WORK_OPEN, fn () => $this->approvals()->revoke($owner, 'password', null, null));
        $this->assertTrue($this->approvals()->isApproved($tenantId));
        $this->assertSame(1, $this->approvals()->status($owner)->openWork);

        DB::table('invoicinghu_nav_transactions')->update(['status' => NavTransaction::DONE]);
        $this->approvals()->revoke($owner, 'password', null, null);
        $this->assertFalse($this->approvals()->isApproved($tenantId));
    }

    public function test_the_withdrawal_needs_the_same_credentials_as_the_approval(): void
    {
        [$tenantId, $owner] = $this->navTenant();
        $this->approvals()->approve($owner, '12345678-2-06', 'password', null, null);

        $this->assertRefused(NavKeyRefused::PASSWORD_INVALID, fn () => $this->approvals()->revoke($owner, 'wrong', null, null));
        $this->assertTrue($this->approvals()->isApproved($tenantId));
    }

    public function test_the_production_flag_cannot_be_turned_off_while_the_tenant_has_an_open_production_transaction(): void
    {
        [$tenantId] = $this->navTenant();
        $other = $this->navTenant()[0];
        $this->switchTenant($tenantId);
        $this->enableFeature(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::tenant($tenantId));
        $this->enableFeature(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::tenant($other));
        $this->insertTransaction($tenantId, 'production', NavTransaction::UNKNOWN);

        try {
            $this->flags()->set(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::tenant($tenantId), false, $this->origin());
            $this->fail('The flag must not be turned off.');
        } catch (FeatureChangeRefused $refused) {
            $this->assertStringContainsString('cannot be turned off', $refused->getMessage());
        }

        $this->assertTrue($this->flags()->set(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::tenant($other), false, $this->origin()));
        $this->assertSame(1, DB::table('core_feature_flags')->where('flag', NavReportingEnvironment::PRODUCTION_FLAG)->where('enabled', true)->count());

        $this->expectException(FeatureChangeRefused::class);
        $this->flags()->forget(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::tenant($tenantId), $this->origin());
    }

    public function test_the_production_flag_can_be_turned_off_when_only_finished_or_test_transactions_exist(): void
    {
        [$tenantId] = $this->navTenant();
        $this->enableFeature(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::tenant($tenantId));
        $this->insertTransaction($tenantId, 'production', NavTransaction::DONE);
        $this->insertTransaction($tenantId, 'production', NavTransaction::FAILED);
        $this->insertTransaction($tenantId, 'test', NavTransaction::SENT);

        $this->assertTrue($this->flags()->set(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::tenant($tenantId), false, $this->origin()));
    }

    public function test_the_platform_wide_production_flag_is_protected_by_any_tenants_open_transaction(): void
    {
        [$tenantId] = $this->navTenant();
        $this->flags()->set(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::platform(), true, $this->origin());
        $this->insertTransaction($tenantId, 'production', NavTransaction::PREPARED);

        $this->expectException(FeatureChangeRefused::class);
        $this->flags()->set(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::platform(), false, $this->origin());
    }

    public function test_an_unrelated_flag_is_never_guarded(): void
    {
        [$tenantId] = $this->navTenant();
        $this->insertTransaction($tenantId, 'production', NavTransaction::SENT);
        $this->flags()->set('invoicing-hu.nav-reporting', FeatureScope::tenant($tenantId), false, $this->origin());

        $this->assertFalse($this->app->make(FeatureFlags::class)->active('invoicing-hu.nav-reporting', new FeatureContext($tenantId)));
    }

    public function test_the_tenant_data_purger_removes_only_the_given_tenants_approval(): void
    {
        [$tenantA, $ownerA] = $this->navTenant();
        $this->approvals()->approve($ownerA, '12345678-2-06', 'password', null, null);
        [$tenantB, $ownerB] = $this->navTenant();
        $this->switchTenant($tenantB);
        $this->approvals()->approve($ownerB, '12345678-2-06', 'password', null, null);

        $purger = new NavProductionApprovalPurger;
        $this->assertSame(1, $purger->purge($tenantA));

        $this->assertFalse($this->approvals()->isApproved($tenantA));
        $this->assertTrue($this->approvals()->isApproved($tenantB));
    }

    public function test_the_production_flag_cannot_be_turned_off_at_user_scope(): void
    {
        [, $owner] = $this->navTenant();
        $this->enableFeature(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::user($owner->id));

        $this->expectException(FeatureChangeRefused::class);

        $this->flags()->set(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::user($owner->id), false, $this->origin());
    }

    public function test_a_user_scoped_override_does_not_change_the_production_environment(): void
    {
        [$tenantId, $owner] = $this->navTenant();
        config(['invoicing-hu.nav.production_enabled' => true]);
        $this->enableFeature(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::user($owner->id));

        $this->assertEquals(NavEnvironment::Test, $this->app->make(NavReportingEnvironment::class)->for($tenantId));
    }

    public function test_the_flag_command_reports_the_refusal_and_keeps_the_flag_on(): void
    {
        [$tenantId] = $this->navTenant();
        $this->enableFeature(NavReportingEnvironment::PRODUCTION_FLAG, FeatureScope::tenant($tenantId));
        $this->insertTransaction($tenantId, 'production', NavTransaction::SENT);

        $exitCode = Artisan::call('ft:flag:disable', ['flag' => NavReportingEnvironment::PRODUCTION_FLAG, '--tenant' => (string) $tenantId, '--by' => 'tester', '--reason' => 'test']);

        $this->assertNotSame(0, $exitCode);
        $this->assertStringContainsString('cannot be turned off', Artisan::output());

        $this->assertTrue($this->app->make(FeatureFlags::class)->active(NavReportingEnvironment::PRODUCTION_FLAG, new FeatureContext($tenantId)));
    }

    private function approvals(): NavProductionApprovals
    {
        $this->app->forgetInstance(NavProductionApprovals::class);

        return $this->app->make(NavProductionApprovals::class);
    }

    private function flags(): ManagesFeatureFlags
    {
        return $this->app->make(ManagesFeatureFlags::class);
    }

    private function origin(): FeatureChangeOrigin
    {
        return new FeatureChangeOrigin('owner', 'console@test');
    }

    private function insertTransaction(int $tenantId, string $environment, string $status): void
    {
        DB::table('invoicinghu_nav_transactions')->insert([
            'tenant_id' => $tenantId,
            'environment' => $environment,
            'operation' => 'manageInvoice',
            'request_id' => 'VND'.strtoupper(bin2hex(random_bytes(9))),
            'transaction_id' => null,
            'status' => $status,
            'payload_sha256' => hash('sha256', $status),
            'payload_path' => 'tenants/'.$tenantId.'/payload.xml',
            'attempts' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assertRefused(string $reason, callable $call): void
    {
        try {
            $call();
            $this->fail('The call must be refused with '.$reason.'.');
        } catch (NavKeyRefused $refused) {
            $this->assertSame($reason, $refused->reason);
        }
    }

    private function assertRefusedKeys(callable $call): void
    {
        $this->assertRefused(NavKeyRefused::UNAVAILABLE, $call);
    }
}
