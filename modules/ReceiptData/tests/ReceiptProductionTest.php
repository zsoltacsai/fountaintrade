<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Features\FeatureChangeOrigin;
use FountainTrade\Core\Contracts\Features\FeatureChangeRefused;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Features\ManagesFeatureFlags;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use FountainTrade\ReceiptData\Services\NavReceiptEndpoint;
use FountainTrade\ReceiptData\Services\ReceiptDataCredentials;
use FountainTrade\ReceiptData\Services\ReceiptProductionApprovals;
use FountainTrade\ReceiptData\Services\ReceiptProductionCredentialManager;
use FountainTrade\ReceiptData\Services\ReceiptProductionRefused;
use FountainTrade\ReceiptData\Tests\Concerns\InteractsWithReceiptDataTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ReceiptProductionTest extends TestCase
{
    use InteractsWithReceiptDataTenants;
    use RefreshDatabase;

    private int $submissionDays = 0;

    private const string SIGNING_KEY = 'prod-signing-key-ZZZ-987';

    private const string PASSWORD = 'Prod-Technical-Password-1';

    private const string EXCHANGE_KEY = 'prod-exchange-key';

    protected function setUp(): void
    {
        parent::setUp();

        config(['receipt-data.production_enabled' => true]);
        $this->enableFeature('receipt-data.enyugta');
    }

    public function test_the_owner_approves_production_use_by_typing_the_tax_number_and_it_is_audited(): void
    {
        [$tenantId, $owner] = $this->receiptTenant();

        $this->approvals()->approve($owner, '12345678-2-06', 'password', '203.0.113.5', 'phpunit');

        $this->assertTrue($this->approvals()->status($owner)->approved);
        $audit = DB::table('core_audit_logs')->where('action', 'receipt_data.production_approval.approved')->where('tenant_id', $tenantId)->first();
        $this->assertNotNull($audit);
        $this->assertSame($owner->id, (int) $audit->actor_id);
        $this->assertSame(['environment' => 'production', 'confirmed_with' => 'tax_number'], json_decode((string) $audit->context, true));
    }

    public function test_the_exact_legal_name_confirms_too_and_a_repeated_approval_is_audited_once(): void
    {
        [, $owner] = $this->receiptTenant();

        $this->approvals()->approve($owner, 'invoice store ltd.', 'password', null, null);
        $this->approvals()->approve($owner, 'Invoice Store Ltd.', 'password', null, null);

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'receipt_data.production_approval.approved')->count());
        $this->assertSame('legal_name', DB::table('receipt_data_production_approvals')->value('confirmed_with'));
    }

    /**
     * @param  array<string, mixed>  $setup
     */
    #[DataProvider('refusedApprovals')]
    public function test_an_approval_without_every_precondition_is_refused_and_stores_nothing(array $setup, string $reason, string $confirmation = '12345678-2-06', string $password = 'password', bool $switchOn = true): void
    {
        config(['receipt-data.production_enabled' => $switchOn]);
        [, $user] = $this->receiptTenant(role: $setup['role'] ?? SystemRole::Owner, entitled: $setup['entitled'] ?? true, twoFactor: $setup['twoFactor'] ?? true);

        if (($setup['flagOff'] ?? false) === true) {
            $this->disableFeature('receipt-data.enyugta');
        }

        $this->assertRefused($reason, fn () => $this->approvals()->approve($user, $confirmation, $password, null, null));

        $this->assertSame(0, DB::table('receipt_data_production_approvals')->count());
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'like', 'receipt_data.production_approval.%')->count());
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string, 2?: string, 3?: string, 4?: bool}>
     */
    public static function refusedApprovals(): iterable
    {
        yield 'wrong typed text' => [[], ReceiptProductionRefused::CONFIRMATION_MISMATCH, '99999999-2-06'];
        yield 'empty typed text' => [[], ReceiptProductionRefused::CONFIRMATION_MISMATCH, ' '];
        yield 'wrong password' => [[], ReceiptProductionRefused::PASSWORD_INVALID, '12345678-2-06', 'wrong'];
        yield 'no two-factor authentication' => [['twoFactor' => false], ReceiptProductionRefused::TWO_FACTOR_REQUIRED];
        yield 'platform switch off' => [[], ReceiptProductionRefused::UNAVAILABLE, '12345678-2-06', 'password', false];
        yield 'module flag off' => [['flagOff' => true], ReceiptProductionRefused::UNAVAILABLE];
        yield 'no package' => [['entitled' => false], ReceiptProductionRefused::UNAVAILABLE];
        yield 'accountant role' => [['role' => SystemRole::Accountant], ReceiptProductionRefused::UNAVAILABLE];
        yield 'manager role' => [['role' => SystemRole::Manager], ReceiptProductionRefused::UNAVAILABLE];
    }

    public function test_an_approval_never_leaks_to_another_tenant(): void
    {
        [$tenantA, $ownerA] = $this->receiptTenant();
        $this->approvals()->approve($ownerA, '12345678-2-06', 'password', null, null);
        [$tenantB, $ownerB] = $this->receiptTenant();
        DB::table('core_tenant_profiles')->where('tenant_id', $tenantB)->update(['tax_number' => '87654321-2-06', 'legal_name' => 'Other Ltd.']);

        $this->assertFalse($this->approvals()->status($ownerB)->approved);
        $this->assertRefused(ReceiptProductionRefused::CONFIRMATION_MISMATCH, fn () => $this->approvals()->approve($ownerB, '12345678-2-06', 'password', null, null));
        $this->assertRefused(ReceiptProductionRefused::CONFIRMATION_MISMATCH, fn () => $this->approvals()->approve($ownerB, 'Invoice Store Ltd.', 'password', null, null));
        $this->assertRefused(ReceiptProductionRefused::NOT_APPROVED, fn () => $this->credentials()->submit($ownerB, $this->values('87654321'), 'password', null, null));

        $this->actAsTenant($tenantA);
        $this->assertTrue($this->approvals()->status($ownerA)->approved);
        $this->assertSame($tenantA, (int) DB::table('receipt_data_production_approvals')->value('tenant_id'));
        $this->assertSame(1, DB::table('receipt_data_production_approvals')->count());
    }

    public function test_the_approval_can_be_withdrawn_only_when_no_production_submission_is_open(): void
    {
        [$tenantId, $owner] = $this->receiptTenant();
        $this->approvals()->approve($owner, '12345678-2-06', 'password', null, null);
        $this->insertSubmission($tenantId, 'production', 'queued');

        $this->assertRefused(ReceiptProductionRefused::PRODUCTION_WORK_OPEN, fn () => $this->approvals()->revoke($owner, 'password', null, null));
        $this->assertTrue($this->approvals()->status($owner)->approved);
        $this->assertSame(1, $this->approvals()->status($owner)->openWork);

        DB::table('receipt_data_submissions')->update(['status' => 'submitted']);
        $this->approvals()->revoke($owner, 'password', null, null);

        $this->assertFalse($this->approvals()->status($owner)->approved);
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'receipt_data.production_approval.revoked')->count());
    }

    public function test_the_production_endpoint_follows_the_approval(): void
    {
        [$tenantId, $owner] = $this->receiptTenant();
        $this->enableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE);

        $this->assertSame(NavEnvironment::Sandbox, NavReceiptEndpoint::environment());

        $this->approvals()->approve($owner, '12345678-2-06', 'password', null, null);
        $this->assertSame(NavEnvironment::Production, NavReceiptEndpoint::environment());

        DB::table('receipt_data_production_approvals')->where('tenant_id', $tenantId)->update(['revoked_at' => now()]);
        $this->assertEquals(NavEnvironment::Sandbox, NavReceiptEndpoint::environment());
    }

    public function test_verified_credentials_are_saved_with_audit_and_never_expose_a_secret(): void
    {
        [$tenantId, $owner] = $this->receiptTenant();
        $this->approvals()->approve($owner, '12345678-2-06', 'password', null, null);
        $this->fakeProductionToken();

        $this->credentials()->submit($owner, $this->values(), 'password', '203.0.113.5', 'phpunit');

        $stored = $this->app->make(ReceiptDataCredentials::class)->for(NavEnvironment::Production);
        $this->assertSame(self::SIGNING_KEY, $stored?->secret('signing_key'));
        $this->assertNotNull(DB::table('receipt_data_production_credentials')->where('tenant_id', $tenantId)->value('verified_at'));
        $this->assertSame($owner->id, (int) DB::table('receipt_data_production_credentials')->value('saved_by'));
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://receipt-if.enyugta.nav.gov.hu/v1/auth/token');
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'bv-receipt-if'));
        $audit = (string) DB::table('core_audit_logs')->where('action', 'receipt_data.production_credentials.saved')->value('context');
        $row = (string) DB::table('receipt_data_production_credentials')->value('credentials');
        foreach ([self::SIGNING_KEY, self::PASSWORD, self::EXCHANGE_KEY, 'techuser'] as $secret) {
            $this->assertStringNotContainsString($secret, $audit);
            $this->assertStringNotContainsString($secret, $row);
        }
        $status = $this->approvals()->status($owner);
        $this->assertTrue($status->credentialsConfigured);
        $this->assertNotNull($status->credentialsVerifiedAt);
    }

    public function test_credentials_rejected_by_nav_are_not_saved_and_the_failure_is_audited_without_secrets(): void
    {
        [$tenantId, $owner] = $this->receiptTenant();
        $this->approvals()->approve($owner, '12345678-2-06', 'password', null, null);
        Http::fake(['*' => Http::response('<GeneralErrorResponse/>', 401)]);

        $this->assertRefused(ReceiptProductionRefused::VERIFICATION_FAILED, fn () => $this->credentials()->submit($owner, $this->values(), 'password', null, null));

        $this->assertSame(0, DB::table('receipt_data_production_credentials')->where('tenant_id', $tenantId)->count());
        $audit = (string) DB::table('core_audit_logs')->where('action', 'receipt_data.production_credentials.verification_failed')->value('context');
        $this->assertSame(['environment' => 'production'], json_decode($audit, true));
    }

    public function test_credentials_are_refused_before_any_nav_call_without_approval_switch_or_matching_tax_number(): void
    {
        [, $owner] = $this->receiptTenant();
        Http::fake();

        $this->assertRefused(ReceiptProductionRefused::NOT_APPROVED, fn () => $this->credentials()->submit($owner, $this->values(), 'password', null, null));

        $this->approvals()->approve($owner, '12345678-2-06', 'password', null, null);
        $this->assertRefused(ReceiptProductionRefused::TAX_NUMBER_MISMATCH, fn () => $this->credentials()->submit($owner, $this->values('87654321'), 'password', null, null));
        $this->assertRefused(ReceiptProductionRefused::CREDENTIALS_INCOMPLETE, fn () => $this->credentials()->submit($owner, [...$this->values(), 'signing_key' => ' '], 'password', null, null));
        $this->assertRefused(ReceiptProductionRefused::PASSWORD_INVALID, fn () => $this->credentials()->submit($owner, $this->values(), 'wrong', null, null));

        config(['receipt-data.production_enabled' => false]);
        $this->assertRefused(ReceiptProductionRefused::UNAVAILABLE, fn () => $this->credentials()->submit($owner, $this->values(), 'password', null, null));

        Http::assertNothingSent();
        $this->assertSame(0, DB::table('receipt_data_production_credentials')->count());
    }

    public function test_a_member_without_the_owner_permission_cannot_manage_the_credentials(): void
    {
        [$tenantId] = $this->receiptTenant();
        [$manager] = [$this->tenantUser($tenantId, SystemRole::Manager)];
        Http::fake();

        $this->assertRefused(ReceiptProductionRefused::UNAVAILABLE, fn () => $this->credentials()->submit($manager, $this->values(), 'password', null, null));
        $this->assertRefused(ReceiptProductionRefused::UNAVAILABLE, fn () => $this->credentials()->revoke($manager, 'password', null, null));
        $this->assertRefused(ReceiptProductionRefused::UNAVAILABLE, fn () => $this->approvals()->status($manager));

        Http::assertNothingSent();
    }

    public function test_the_credentials_can_be_revoked_and_another_tenants_credentials_stay(): void
    {
        [$tenantA, $ownerA] = $this->receiptTenant();
        $this->approvals()->approve($ownerA, '12345678-2-06', 'password', null, null);
        $this->fakeProductionToken();
        $this->credentials()->submit($ownerA, $this->values(), 'password', null, null);
        [$tenantB, $ownerB] = $this->receiptTenant();

        $this->credentials()->revoke($ownerB, 'password', null, null);
        $this->assertSame(1, DB::table('receipt_data_production_credentials')->where('tenant_id', $tenantA)->count());

        $this->actAsTenant($tenantA);
        $this->credentials()->revoke($ownerA, 'password', '203.0.113.5', 'phpunit');
        $this->assertSame(0, DB::table('receipt_data_production_credentials')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'receipt_data.production_credentials.revoked')->where('tenant_id', $tenantA)->count());
        $this->assertSame(0, DB::table('core_audit_logs')->where('tenant_id', $tenantB)->where('action', 'like', 'receipt_data.production_credentials.%')->count());
    }

    public function test_the_production_flag_cannot_be_turned_off_while_a_production_submission_is_open(): void
    {
        [$tenantId] = $this->receiptTenant();
        [$otherTenantId] = $this->receiptTenant();
        $this->actAsTenant($tenantId);
        $this->enableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE, FeatureScope::tenant($tenantId));
        $this->enableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE, FeatureScope::tenant($otherTenantId));
        $this->insertSubmission($tenantId, 'production', 'retry_scheduled');
        $this->insertSubmission($otherTenantId, 'production', 'submitted');

        try {
            $this->flags()->set(NavReceiptEndpoint::PRODUCTION_FEATURE, FeatureScope::tenant($tenantId), false, $this->origin());
            $this->fail('The flag must not be turned off.');
        } catch (FeatureChangeRefused $refused) {
            $this->assertStringContainsString('cannot be turned off', $refused->getMessage());
        }

        $this->assertTrue($this->app->make(FeatureFlags::class)->active(NavReceiptEndpoint::PRODUCTION_FEATURE, new FeatureContext($tenantId)));
        $this->assertTrue($this->flags()->set(NavReceiptEndpoint::PRODUCTION_FEATURE, FeatureScope::tenant($otherTenantId), false, $this->origin()));
    }

    public function test_the_flag_command_reports_the_refusal_and_sandbox_or_finished_work_is_no_obstacle(): void
    {
        [$tenantId] = $this->receiptTenant();
        $this->enableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE, FeatureScope::tenant($tenantId));
        $this->insertSubmission($tenantId, 'sandbox', 'queued');
        $this->insertSubmission($tenantId, 'production', 'submitted');
        $this->insertSubmission($tenantId, 'production', 'rejected');
        $conflict = $this->insertSubmission($tenantId, 'production', 'conflict');

        $exitCode = Artisan::call('ft:flag:disable', ['flag' => NavReceiptEndpoint::PRODUCTION_FEATURE, '--tenant' => (string) $tenantId, '--by' => 'tester', '--reason' => 'test']);
        $this->assertNotSame(0, $exitCode);
        $this->assertStringContainsString('cannot be turned off', Artisan::output());

        DB::table('receipt_data_submissions')->where('id', $conflict)->update(['status' => 'submitted']);

        $this->assertSame(0, Artisan::call('ft:flag:disable', ['flag' => NavReceiptEndpoint::PRODUCTION_FEATURE, '--tenant' => (string) $tenantId, '--by' => 'tester', '--reason' => 'test']));
    }

    public function test_the_production_flag_cannot_be_turned_off_at_user_scope_and_a_user_override_changes_nothing(): void
    {
        [, $owner] = $this->receiptTenant();
        $this->enableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE, FeatureScope::user($owner->id));
        $this->actingAs($owner);
        $this->approvals()->approve($owner, '12345678-2-06', 'password', null, null);

        $this->assertEquals(NavEnvironment::Sandbox, NavReceiptEndpoint::environment());

        $this->expectException(FeatureChangeRefused::class);
        $this->flags()->set(NavReceiptEndpoint::PRODUCTION_FEATURE, FeatureScope::user($owner->id), false, $this->origin());
    }

    public function test_an_uncertain_production_outcome_also_protects_the_platform_wide_flag(): void
    {
        [$tenantId] = $this->receiptTenant();
        $this->flags()->set(NavReceiptEndpoint::PRODUCTION_FEATURE, FeatureScope::platform(), true, $this->origin());
        $id = $this->insertSubmission($tenantId, 'production', 'failed');
        DB::table('receipt_data_submissions')->where('id', $id)->update(['outcome_uncertain' => true]);

        $this->expectException(FeatureChangeRefused::class);
        $this->flags()->set(NavReceiptEndpoint::PRODUCTION_FEATURE, FeatureScope::platform(), false, $this->origin());
    }

    public function test_the_settings_page_exposes_the_production_state_only_to_the_owner_and_no_secret(): void
    {
        [$tenantId, $owner] = $this->receiptTenant();
        $this->approvals()->approve($owner, '12345678-2-06', 'password', null, null);
        $this->fakeProductionToken();
        $this->credentials()->submit($owner, $this->values(), 'password', null, null);
        $manager = $this->tenantUser($tenantId, SystemRole::Manager);

        $page = $this->actingAs($owner)->get(route('receipt-data.settings'))
            ->assertOk()
            ->assertInertia(fn ($inertia) => $inertia
                ->component('receipt-data/Settings')
                ->where('production.approved', true)
                ->where('production.credentials_configured', true));
        foreach ([self::SIGNING_KEY, self::PASSWORD, self::EXCHANGE_KEY] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $page->getContent());
        }

        $this->actingAs($manager)->get(route('receipt-data.settings'))
            ->assertOk()
            ->assertInertia(fn ($inertia) => $inertia->where('production', null));
    }

    public function test_the_http_endpoints_approve_save_and_refuse(): void
    {
        [$tenantId, $owner] = $this->receiptTenant();
        $this->fakeProductionToken();
        $manager = $this->tenantUser($tenantId, SystemRole::Manager);
        $approval = ['confirmation' => '12345678-2-06', 'current_password' => 'password'];

        $this->actingAs($manager)->postJson(route('receipt-data.production.approval.approve'), $approval)->assertForbidden();
        $this->actingAs($owner)->postJson(route('receipt-data.production.approval.approve'), ['confirmation' => 'nope', 'current_password' => 'password'])->assertUnprocessable()->assertJsonValidationErrors('confirmation');
        $this->actingAs($owner)->postJson(route('receipt-data.production.approval.approve'), [])->assertUnprocessable()->assertJsonValidationErrors(['confirmation', 'current_password']);
        $this->actingAs($owner)->postJson(route('receipt-data.production.approval.approve'), $approval)->assertOk()->assertJsonPath('production.approved', true);

        $response = $this->actingAs($owner)->postJson(route('receipt-data.production.credentials.save'), [...$this->values(), 'current_password' => 'password'])
            ->assertOk()
            ->assertJsonPath('production.credentials_configured', true);
        foreach ([self::SIGNING_KEY, self::PASSWORD, self::EXCHANGE_KEY] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $response->getContent());
        }

        $this->actingAs($owner)->postJson(route('receipt-data.production.credentials.revoke'), ['current_password' => 'password'])->assertOk()->assertJsonPath('production.credentials_configured', false);
        $this->actingAs($owner)->postJson(route('receipt-data.production.approval.revoke'), ['current_password' => 'password'])->assertOk()->assertJsonPath('production.approved', false);
        $this->app->make('auth')->forgetGuards();
        $this->postJson(route('receipt-data.production.approval.approve'), $approval)->assertNotFound();
    }

    /**
     * @return array{0: int, 1: User}
     */
    private function receiptTenant(SystemRole $role = SystemRole::Owner, bool $entitled = true, bool $twoFactor = true): array
    {
        [$tenantId, $user] = $this->tenantWithMember($role, $entitled);
        DB::table('core_tenant_profiles')->where('tenant_id', $tenantId)->update(['tax_number' => '12345678-2-06', 'headquarters_country' => 'HU']);
        $this->actAsTenant($tenantId);

        if (! $twoFactor) {
            $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        }

        return [$tenantId, $user];
    }

    private function tenantUser(int $tenantId, SystemRole $role): User
    {
        $user = User::factory()->withTwoFactor()->create();
        DB::table('core_tenant_user')->insert(['tenant_id' => $tenantId, 'user_id' => $user->id, 'status' => 'active', 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('core_model_has_roles')->insert([
            'role_id' => DB::table('core_roles')->whereNull('tenant_id')->where('guard_name', TenantPermissions::GUARD)->where('name', $role->value)->value('id'),
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
            'tenant_id' => $tenantId,
        ]);

        return $user;
    }

    private function approvals(): ReceiptProductionApprovals
    {
        return $this->app->make(ReceiptProductionApprovals::class);
    }

    private function credentials(): ReceiptProductionCredentialManager
    {
        return $this->app->make(ReceiptProductionCredentialManager::class);
    }

    private function flags(): ManagesFeatureFlags
    {
        return $this->app->make(ManagesFeatureFlags::class);
    }

    private function origin(): FeatureChangeOrigin
    {
        return new FeatureChangeOrigin('owner', 'console@test');
    }

    /**
     * @return array<string, string>
     */
    private function values(string $taxNumber = '12345678'): array
    {
        return ['login' => 'techuser', 'password' => self::PASSWORD, 'tax_number' => $taxNumber, 'signing_key' => self::SIGNING_KEY, 'exchange_key' => self::EXCHANGE_KEY];
    }

    private function fakeProductionToken(): void
    {
        Http::fake(['*/auth/token' => Http::response('<AuthTokenResponse xmlns="http://schemas.nav.gov.hu/NTCA/1.0/receipt"><token>production-token</token><validTo>'.(new DateTimeImmutable('+5 minutes'))->format('Y-m-d\TH:i:s.v\Z').'</validTo></AuthTokenResponse>')]);
    }

    private function insertSubmission(int $tenantId, string $environment, string $status): int
    {
        return (int) DB::table('receipt_data_submissions')->insertGetId([
            'tenant_id' => $tenantId,
            'applicable_date' => CarbonImmutable::parse('2026-10-01')->addDays($this->submissionDays++)->toDateString(),
            'environment' => $environment,
            'currency_code' => 'HUF',
            'serial_number' => bin2hex(random_bytes(6)),
            'payload' => '{}',
            'payload_hash' => str_repeat('a', 64),
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function assertRefused(string $reason, callable $call): void
    {
        try {
            $call();
            $this->fail('The call must be refused with '.$reason.'.');
        } catch (ReceiptProductionRefused $refused) {
            $this->assertSame($reason, $refused->reason);
            foreach ([self::SIGNING_KEY, self::PASSWORD, self::EXCHANGE_KEY] as $secret) {
                $this->assertStringNotContainsString($secret, $refused->getMessage());
            }
        }
    }
}
