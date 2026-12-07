<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Privacy;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccess;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessKind;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessLog;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tests\Concerns\InteractsWithAuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PersonalDataAccessLogTest extends TestCase
{
    use InteractsWithAuditLog;
    use RefreshDatabase;

    public function test_an_access_is_recorded_with_the_purpose_the_count_and_the_data_categories_but_no_values(): void
    {
        $tenant = Tenant::create(['name' => 'Access Store']);
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->log()->record(new PersonalDataAccess(
            kind: PersonalDataAccessKind::Viewed,
            subjectType: 'customers_customer',
            subjectId: 42,
            count: 1,
            purpose: 'customer_lookup',
            fields: ['identity', 'contact'],
            tenantId: $tenant->id,
        ));

        $row = $this->auditRow('privacy.access.viewed');
        $context = $this->auditContext($row);

        $this->assertSame($tenant->id, (int) $row['tenant_id']);
        $this->assertSame($user->id, (int) $row['actor_id']);
        $this->assertSame('user', $row['actor_type']);
        $this->assertSame('customers_customer', $row['subject_type']);
        $this->assertSame('42', $row['subject_id']);
        $this->assertSame(
            ['purpose' => 'customer_lookup', 'count' => 1, 'fields' => ['identity', 'contact'], 'filtered' => false],
            $context,
        );
    }

    public function test_an_access_without_a_signed_in_user_is_attributed_to_the_system(): void
    {
        $this->log()->record(new PersonalDataAccess(PersonalDataAccessKind::Listed, 'core_member', null, 3, 'member_management'));

        $row = $this->auditRow('privacy.access.listed');

        $this->assertNull($row['actor_id']);
        $this->assertSame('system', $row['actor_type']);
        $this->assertNull($row['subject_id']);
    }

    public function test_a_repeated_access_within_the_window_is_recorded_once(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $access = new PersonalDataAccess(PersonalDataAccessKind::Listed, 'customers_customer', null, 5, 'customer_management');

        $this->log()->record($access);
        $this->log()->record($access);

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'privacy.access.listed')->count());

        $this->log()->record(new PersonalDataAccess(PersonalDataAccessKind::Listed, 'customers_customer', null, 5, 'customer_management', filtered: true));
        $this->log()->record(new PersonalDataAccess(PersonalDataAccessKind::Viewed, 'customers_customer', 7, 1, 'customer_management'));
        $this->log()->record(new PersonalDataAccess(PersonalDataAccessKind::Viewed, 'customers_customer', 8, 1, 'customer_management'));

        $this->assertSame(2, DB::table('core_audit_logs')->where('action', 'privacy.access.listed')->count());
        $this->assertSame(2, DB::table('core_audit_logs')->where('action', 'privacy.access.viewed')->count());
    }

    public function test_the_same_access_in_two_tenants_is_recorded_for_each_tenant(): void
    {
        $first = Tenant::create(['name' => 'Dedupe One']);
        $second = Tenant::create(['name' => 'Dedupe Two']);
        $this->actingAs(User::factory()->create());
        $access = new PersonalDataAccess(PersonalDataAccessKind::Listed, 'customers_customer', null, 5, 'customer_management');
        $context = $this->app->make(ManagesTenantContext::class);

        $context->runAs($first->id, fn () => $this->log()->record($access));
        $context->runAs($first->id, fn () => $this->log()->record($access));
        $context->runAs($second->id, fn () => $this->log()->record($access));

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'privacy.access.listed')->where('tenant_id', $first->id)->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'privacy.access.listed')->where('tenant_id', $second->id)->count());
    }

    public function test_the_window_can_be_switched_off(): void
    {
        config(['core_audit.access_dedupe_seconds' => 0]);
        $access = new PersonalDataAccess(PersonalDataAccessKind::Exported, 'customers_customer', null, 5, 'data_export');

        $this->log()->record($access);
        $this->log()->record($access);

        $this->assertSame(2, DB::table('core_audit_logs')->where('action', 'privacy.access.exported')->count());
    }

    public function test_the_access_entries_have_their_own_retention_window(): void
    {
        $now = CarbonImmutable::now();
        $this->record('test.old', $now->subDays(100));
        $this->record('privacy.access.viewed', $now->subDays(100));
        $this->record('privacy.access.listed', $now->subDays(800));

        $this->assertSame(0, Artisan::call('ft:audit:prune', ['--days' => 30]));

        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'test.old')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'privacy.access.viewed')->count());
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'privacy.access.listed')->count());
    }

    public function test_the_access_window_can_be_overridden_and_disabled(): void
    {
        $now = CarbonImmutable::now();
        $this->record('privacy.access.viewed', $now->subDays(100));

        $this->assertSame(0, Artisan::call('ft:audit:prune', ['--days' => 30, '--access-days' => 0]));
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'privacy.access.viewed')->count());

        $this->assertSame(0, Artisan::call('ft:audit:prune', ['--days' => 30, '--access-days' => 50]));
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'privacy.access.viewed')->count());
    }

    public function test_the_dry_run_reports_both_cutoffs(): void
    {
        $this->record('privacy.access.viewed', CarbonImmutable::now()->subDays(100));

        Artisan::call('ft:audit:prune', ['--days' => 30, '--access-days' => 50, '--dry-run' => true]);
        $output = Artisan::output();

        $this->assertStringContainsString('Would delete 1 audit log entries older than '.CarbonImmutable::now()->subDays(30)->format('Y-m-d'), $output);
        $this->assertStringContainsString('personal data access entries: older than '.CarbonImmutable::now()->subDays(50)->format('Y-m-d'), $output);

        Artisan::call('ft:audit:prune', ['--days' => 30, '--access-days' => 0, '--dry-run' => true]);

        $this->assertStringContainsString('personal data access entries: kept', Artisan::output());
    }

    private function log(): PersonalDataAccessLog
    {
        return $this->app->make(PersonalDataAccessLog::class);
    }

    private function record(string $action, CarbonImmutable $occurredAt): void
    {
        $this->app->make(AuditLog::class)->record(new AuditEntry(action: $action, occurredAt: $occurredAt));
    }
}
