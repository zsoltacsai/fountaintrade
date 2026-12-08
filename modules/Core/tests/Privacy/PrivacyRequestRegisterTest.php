<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimes;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequestClosed;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequests;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequestStatus;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequestType;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PrivacyRequestRegisterTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_deadline_follows_the_regime_of_the_tenant(): void
    {
        CarbonImmutable::setTestNow('2026-12-09 10:00:00');
        $hungarian = Tenant::create(['name' => 'Budapest Store', 'country_code' => 'HU']);
        $american = Tenant::create(['name' => 'Texas Store', 'country_code' => 'US']);

        foreach ([$hungarian, $american] as $tenant) {
            $regime = $this->app->make(PrivacyRegimes::class)->forTenant($tenant->id);
            $request = $this->requests()->open($tenant->id, PrivacyRequestType::Access, 'customer', 7, 'email');

            $this->assertSame($regime->key->value, $request->regime);
            $this->assertTrue($request->receivedAt->addDays($regime->requestDeadlineDays)->equalTo($request->dueAt));
            $this->assertSame(PrivacyRequestStatus::Open, $request->status);
        }

        CarbonImmutable::setTestNow();
    }

    public function test_a_request_can_be_extended_once_by_the_regime_extension(): void
    {
        $tenant = Tenant::create(['name' => 'Budapest Store', 'country_code' => 'HU']);
        $regime = $this->app->make(PrivacyRegimes::class)->forTenant($tenant->id);
        $request = $this->requests()->open($tenant->id, PrivacyRequestType::Erasure, 'customer', 7, 'post');

        $extended = $this->requests()->extend($request->id, $tenant->id, null);
        $again = $this->requests()->extend($request->id, $tenant->id, null);

        $this->assertNotNull($extended->extendedUntil);
        $this->assertTrue($request->dueAt->addDays($regime->requestExtensionDays)->equalTo($extended->extendedUntil));
        $this->assertTrue($extended->extendedUntil->equalTo($again->extendedUntil));
        $this->assertTrue($extended->effectiveDueAt()->equalTo($extended->extendedUntil));
    }

    public function test_completing_and_rejecting_close_the_request_and_cannot_be_repeated(): void
    {
        $tenant = Tenant::create(['name' => 'Budapest Store', 'country_code' => 'HU']);
        $completed = $this->requests()->open($tenant->id, PrivacyRequestType::Access, 'customer', 7, 'email');
        $rejected = $this->requests()->open($tenant->id, PrivacyRequestType::Objection, 'customer', 8, 'email');

        $done = $this->requests()->complete($completed->id, $tenant->id, null, ['records' => 3]);
        $refused = $this->requests()->reject($rejected->id, $tenant->id, null, 'identity_unverified');

        $this->assertSame(PrivacyRequestStatus::Completed, $done->status);
        $this->assertSame(['records' => 3], $done->outcome);
        $this->assertNotNull($done->completedAt);
        $this->assertSame(PrivacyRequestStatus::Rejected, $refused->status);
        $this->assertSame('identity_unverified', $refused->rejectionReason);

        $this->expectException(PrivacyRequestClosed::class);
        $this->requests()->complete($completed->id, $tenant->id, null);
    }

    public function test_opening_is_idempotent_per_open_type_and_subject(): void
    {
        $tenant = Tenant::create(['name' => 'Budapest Store', 'country_code' => 'HU']);

        $first = $this->requests()->open($tenant->id, PrivacyRequestType::Access, 'customer', 7, 'email');
        $second = $this->requests()->open($tenant->id, PrivacyRequestType::Access, 'customer', 7, 'phone');
        $this->requests()->open($tenant->id, PrivacyRequestType::Erasure, 'customer', 7, 'email');
        $this->requests()->open($tenant->id, PrivacyRequestType::Access, 'customer', 8, 'email');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(3, DB::table('core_privacy_requests')->count());

        $this->requests()->complete($first->id, $tenant->id, null);
        $third = $this->requests()->open($tenant->id, PrivacyRequestType::Access, 'customer', 7, 'email');

        $this->assertNotSame($first->id, $third->id);
    }

    public function test_an_open_request_past_its_deadline_is_overdue(): void
    {
        $tenant = Tenant::create(['name' => 'Budapest Store', 'country_code' => 'HU']);
        $request = $this->requests()->open($tenant->id, PrivacyRequestType::Access, 'customer', 7, 'email');

        $this->assertFalse($request->isOverdue(CarbonImmutable::now()));
        $this->assertTrue($request->isOverdue($request->dueAt->addMinute()));
    }

    public function test_requests_are_isolated_between_tenants(): void
    {
        $first = Tenant::create(['name' => 'First Store', 'country_code' => 'HU']);
        $second = Tenant::create(['name' => 'Second Store', 'country_code' => 'HU']);
        $request = $this->requests()->open($first->id, PrivacyRequestType::Access, 'customer', 7, 'email');

        $this->assertNull($this->requests()->find($request->id, $second->id));
        $this->assertSame([], $this->requests()->forTenant($second->id));
        $this->assertCount(1, $this->requests()->forTenant($first->id));
    }

    public function test_the_register_and_the_audit_trail_store_no_personal_value(): void
    {
        $tenant = Tenant::create(['name' => 'Budapest Store', 'country_code' => 'HU']);
        $request = $this->requests()->open($tenant->id, PrivacyRequestType::Rectification, 'customer', 7, 'phone');
        $this->requests()->complete($request->id, $tenant->id, null);

        $row = (array) DB::table('core_privacy_requests')->first();
        $audit = DB::table('core_audit_logs')->where('action', 'like', 'privacy.request.%')->pluck('action')->sort()->values()->all();

        $this->assertSame('customer', $row['subject_type']);
        $this->assertSame('7', $row['subject_id']);
        $this->assertSame(['privacy.request.completed', 'privacy.request.opened'], $audit);
        $this->assertSame([], array_diff(array_keys($row), [
            'id', 'tenant_id', 'type', 'status', 'subject_type', 'subject_id', 'regime', 'channel', 'requested_by', 'handled_by',
            'received_at', 'due_at', 'extended_until', 'reminded_at', 'overdue_notified_at', 'completed_at', 'rejection_reason', 'outcome', 'created_at', 'updated_at',
        ]));
    }

    private function requests(): PrivacyRequests
    {
        return $this->app->make(PrivacyRequests::class);
    }
}
