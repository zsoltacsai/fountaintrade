<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Core\Contracts\Tenancy\TenantOwners;
use FountainTrade\Invoicing\Contracts\Country\AuthorityOutage;
use FountainTrade\Invoicing\Contracts\Country\TaxReportingState;
use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRejected;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\InvoicingOwn\Console\CheckReportingDeadlines;
use FountainTrade\InvoicingOwn\Deadlines\IssuanceBlock;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Models\OwnInvoicingSetting;
use FountainTrade\InvoicingOwn\Providers\OwnIssuanceGate;
use FountainTrade\InvoicingOwn\Tests\Concerns\ReportsToTaxAuthority;
use FountainTrade\InvoicingOwn\Tests\Fakes\ScriptedTaxAuthorityReporter;
use FountainTrade\InvoicingOwn\Tests\Fakes\StubCountryProfile;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class OwnReportingDeadlinesTest extends TestCase
{
    use RefreshDatabase;
    use ReportsToTaxAuthority;

    private CarbonImmutable $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = CarbonImmutable::parse('2027-01-11 08:00:00');
        $this->travelTo($this->base);
    }

    public function test_every_threshold_alerts_once_and_the_block_starts_at_the_deadline(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'dl-thresholds');

        $this->at(3);
        $this->check(0);
        $this->assertFalse($this->blocked($tenantId));

        $this->at(4);
        $this->check(1);
        $this->check(0);
        $this->assertSame(1, $this->notices($owner, 'stuck'));
        $this->assertFalse($this->blocked($tenantId));

        $this->at(23);
        $this->check(0);
        $this->assertFalse($this->blocked($tenantId));

        $this->at(24);
        $this->check(1);
        $this->check(0);
        $this->assertSame(1, $this->notices($owner, 'blocking'));
        $this->assertTrue($this->blocked($tenantId));

        $this->at(40);
        $this->check(1);
        $this->check(0);
        $this->assertSame(1, $this->notices($owner, 'urgent'));
        $this->assertSame(3, DB::table('invoicing_own_deadline_alerts')->where('tenant_id', $tenantId)->count());
        $this->assertSame(3, $this->notices($owner));
    }

    public function test_a_late_first_check_sends_only_the_highest_reached_level(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'dl-late');

        $this->at(41);
        $this->check(1);
        $this->check(0);

        $this->assertSame(1, $this->notices($owner));
        $this->assertSame(1, $this->notices($owner, 'urgent'));
        $this->assertSame(3, DB::table('invoicing_own_deadline_alerts')->where('tenant_id', $tenantId)->count());
        $this->assertTrue($this->blocked($tenantId));
    }

    #[DataProvider('ownSideStates')]
    public function test_only_reports_stuck_on_the_own_side_count(TaxReportingState $state, bool $blocks): void
    {
        [$tenantId] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'dl-state-'.$state->value);
        DB::table('invoicing_own_tax_reports')->update(['status' => $state->value]);

        $this->at(30);
        $this->check($blocks ? 1 : 0);

        $this->assertSame($blocks, $this->blocked($tenantId));
    }

    /**
     * @return iterable<string, array{TaxReportingState, bool}>
     */
    public static function ownSideStates(): iterable
    {
        yield 'pending' => [TaxReportingState::Pending, true];
        yield 'retry later' => [TaxReportingState::RetryLater, true];
        yield 'unknown' => [TaxReportingState::Unknown, true];
        yield 'halted' => [TaxReportingState::Halted, true];
        yield 'awaiting the authority result' => [TaxReportingState::AwaitingResult, false];
        yield 'accepted' => [TaxReportingState::Accepted, false];
        yield 'accepted with warnings' => [TaxReportingState::AcceptedWithWarnings, false];
    }

    public function test_an_authority_outage_suspends_the_alerts_and_the_block_and_the_clock_restarts_when_it_ends(): void
    {
        [$tenantId, $reporter, $owner] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'dl-outage');
        $reporter->outages = [new AuthorityOutage($this->base->addHour(), null)];

        $this->at(30);
        $this->check(0);
        $this->assertFalse($this->blocked($tenantId));
        $this->assertSame(0, $this->notices($owner));

        $reporter->outages = [new AuthorityOutage($this->base->addHour(), $this->base->addHours(30))];
        $this->at(33);
        $this->check(0);
        $this->assertFalse($this->blocked($tenantId));

        $this->at(34);
        $this->check(1);
        $this->assertSame(1, $this->notices($owner, 'stuck'));
        $this->assertFalse($this->blocked($tenantId));

        $this->at(53);
        $this->check(0);
        $this->assertFalse($this->blocked($tenantId));

        $this->at(54);
        $this->check(1);
        $this->assertTrue($this->blocked($tenantId));
    }

    public function test_an_outage_that_ended_before_the_invoice_was_issued_does_not_move_the_deadline(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->outages = [new AuthorityOutage($this->base->subHours(10), $this->base->subHours(2))];
        $this->issueInvoice($tenantId, 'dl-old-outage');

        $this->at(24);
        $this->check(1);

        $this->assertTrue($this->blocked($tenantId));
    }

    public function test_an_outage_that_was_open_when_the_invoice_was_issued_moves_the_deadline_to_its_end(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $reporter->outages = [new AuthorityOutage($this->base->subHours(2), $this->base->addHours(6))];
        $this->issueInvoice($tenantId, 'dl-open-outage');

        $this->at(24);
        $this->check(1);
        $this->assertFalse($this->blocked($tenantId));

        $this->at(30);
        $this->check(1);
        $this->assertTrue($this->blocked($tenantId));
    }

    public function test_a_blocked_tenant_cannot_issue_a_new_invoice_but_can_still_issue_a_storno(): void
    {
        [$tenantId] = $this->reportingTenant();
        $original = $this->issueInvoice($tenantId, 'dl-blocked-original');
        $this->at(25);
        $this->check(1);
        $this->assertTrue($this->blocked($tenantId));
        $provider = $this->ownProvider();
        $credentials = new InvoiceProviderCredentials('own', []);
        $next = $this->invoiceData(id: $this->insertInvoiceRow($tenantId, 'dl-blocked-next'), tenantId: $tenantId);

        try {
            $provider->isLocallyReady($next, InvoiceOperation::Issue, null, $credentials);
            $this->fail('The readiness check must refuse a new invoice while issuing is blocked.');
        } catch (InvalidInvoice $exception) {
            $this->assertSame('issuance_blocked', $exception->reason);
        }

        try {
            $provider->issue($next, $credentials, 'dl-blocked-next');
            $this->fail('The provider must refuse a new invoice while issuing is blocked.');
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame('issuance_blocked', $rejection->reason);
        }

        $this->assertSame(1, OwnDocument::query()->count());
        $this->assertTrue($provider->supportsOperation(InvoiceOperation::Storno));
        $this->assertTrue($provider->supportsOperation(InvoiceOperation::Modification));
        $this->issueStorno($tenantId, $original, 'dl-blocked-storno');
        $this->assertSame(2, OwnDocument::query()->count());
    }

    public function test_the_block_is_released_and_audited_when_the_reports_are_settled(): void
    {
        [$tenantId] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'dl-release');
        $this->at(25);
        $this->check(1);
        $this->assertTrue($this->blocked($tenantId));

        DB::table('invoicing_own_tax_reports')->update(['status' => TaxReportingState::Accepted->value, 'accepted_at' => now()]);
        $this->at(26);
        $this->check(0);

        $this->assertFalse($this->blocked($tenantId));
        $this->assertNull(OwnInvoicingSetting::query()->where('tenant_id', $tenantId)->value('issuance_block_reason'));
        $this->assertSame(['invoicing-own.issuance.blocked', 'invoicing-own.issuance.unblocked'], DB::table('core_audit_logs')
            ->where('tenant_id', $tenantId)
            ->whereIn('action', ['invoicing-own.issuance.blocked', 'invoicing-own.issuance.unblocked'])
            ->orderBy('id')
            ->pluck('action')
            ->all());
    }

    public function test_the_block_of_one_tenant_does_not_touch_another_tenant(): void
    {
        [$tenantA, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantA, 'dl-iso-a');
        $this->at(25);
        $this->check(1);
        $this->assertTrue($this->blocked($tenantA));

        [$tenantB] = $this->readyTenant('FT', [new StubCountryProfile('HU', $reporter)]);

        $this->actAsTenant($tenantB);
        $this->assertFalse($this->app->make(IssuanceBlock::class)->active());
        $this->assertFalse($this->blocked($tenantB));
        $this->actAsTenant($tenantA);
        $this->assertTrue($this->app->make(IssuanceBlock::class)->active());
    }

    public function test_the_notices_carry_the_document_number_and_no_buyer_data(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'dl-privacy');
        $number = (string) OwnDocument::query()->value('document_number');

        $this->at(41);
        $this->check(1);

        $stored = (string) DB::table('core_notifications')->where('notifiable_id', $owner->id)->value('data');
        $this->assertStringContainsString($number, $stored);
        $this->assertStringNotContainsString('Test Buyer', $stored);
        $auditContext = (string) DB::table('core_audit_logs')->where('tenant_id', $tenantId)->where('action', 'invoicing-own.deadline.urgent')->value('context');
        $this->assertStringNotContainsString('Test Buyer', $auditContext);
    }

    public function test_a_rejected_report_that_stays_unfixed_for_three_working_days_asks_for_manual_reporting_once(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'dl-rejected');
        DB::table('invoicing_own_tax_reports')->update(['status' => TaxReportingState::Rejected->value, 'updated_at' => $this->base]);

        $this->travelTo($this->base->addDays(2));
        $this->check(0);

        $this->travelTo($this->base->addDays(3));
        $this->check(1);
        $this->check(0);

        $this->assertSame(1, $this->notices($owner, 'manual'));
        $this->assertFalse($this->blocked($tenantId));
    }

    public function test_weekends_do_not_count_as_working_days(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->travelTo(CarbonImmutable::parse('2027-01-15 08:00:00'));
        $this->issueInvoice($tenantId, 'dl-weekend');
        DB::table('invoicing_own_tax_reports')->update(['status' => TaxReportingState::Rejected->value, 'updated_at' => now()]);

        $this->travelTo(CarbonImmutable::parse('2027-01-18 08:00:00'));
        $this->check(0);
        $this->travelTo(CarbonImmutable::parse('2027-01-20 08:00:00'));
        $this->check(1);

        $this->assertSame(1, $this->notices($owner, 'manual'));
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidThresholds')]
    public function test_invalid_thresholds_stop_the_command_with_an_error_and_change_nothing(array $override, string $key): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'dl-invalid');
        config(['invoicing-own.deadlines' => [...config('invoicing-own.deadlines'), ...$override]]);
        $this->at(30);

        $pending = $this->artisan(CheckReportingDeadlines::NAME);
        $this->assertInstanceOf(PendingCommand::class, $pending);
        $pending->expectsOutputToContain($key)->assertFailed();

        $this->assertFalse($this->blocked($tenantId));
        $this->assertSame(0, $this->notices($owner));
        $this->assertSame(0, DB::table('invoicing_own_deadline_alerts')->count());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidThresholds(): iterable
    {
        yield 'text' => [['block_hours' => 'soon'], 'block_hours'];
        yield 'zero' => [['stuck_hours' => 0], 'stuck_hours'];
        yield 'negative' => [['urgent_hours' => -1], 'urgent_hours'];
        yield 'missing' => [['block_hours' => null], 'block_hours'];
        yield 'stuck after the block' => [['stuck_hours' => 24], 'stuck_hours'];
        yield 'block after the urgent notice' => [['block_hours' => 40], 'block_hours'];
        yield 'urgent at the 48 hour limit' => [['urgent_hours' => 48], 'urgent_hours'];
        yield 'too many rejected days' => [['rejected_working_days' => 11], 'rejected_working_days'];
    }

    public function test_a_failing_notice_is_retried_by_the_next_check_without_a_duplicate(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'dl-retry');
        $this->at(5);

        $this->app->extend(AuditLog::class, static fn (AuditLog $audit): AuditLog => new class($audit) implements AuditLog
        {
            private bool $failed = false;

            public function __construct(private readonly AuditLog $inner) {}

            public function record(AuditEntry $entry): void
            {
                if (! $this->failed && $entry->action === 'invoicing-own.deadline.stuck') {
                    $this->failed = true;

                    throw new RuntimeException('audit unavailable');
                }

                $this->inner->record($entry);
            }

            public function recent(?int $tenantId = null, int $limit = 50): array
            {
                return $this->inner->recent($tenantId, $limit);
            }
        });

        $this->check(0);
        $this->assertNull(DB::table('invoicing_own_deadline_alerts')->where('level', 'stuck')->value('completed_at'));
        $this->assertSame(1, $this->notices($owner, 'stuck'));
        $this->check(1);
        $this->check(0);
        $this->assertSame(1, $this->notices($owner, 'stuck'));
        $this->assertNotNull(DB::table('invoicing_own_deadline_alerts')->where('level', 'stuck')->value('completed_at'));
    }

    public function test_a_failed_delivery_to_one_recipient_is_retried_for_that_recipient_only(): void
    {
        [$tenantId, , $owner] = $this->reportingTenant();
        $second = User::factory()->create();
        $this->issueInvoice($tenantId, 'dl-recipients');
        $this->app->instance(TenantOwners::class, new class([$owner, $second]) implements TenantOwners
        {
            /**
             * @param  list<User>  $owners
             */
            public function __construct(private readonly array $owners) {}

            public function of(int $tenantId): array
            {
                return $this->owners;
            }
        });
        $this->app->extend(NotificationCenter::class, static fn (NotificationCenter $center): NotificationCenter => new class($center, $second->id) implements NotificationCenter
        {
            private bool $failed = false;

            public function __construct(private readonly NotificationCenter $inner, private readonly int $failFor) {}

            public function send(User $recipient, Notification $notification, ?int $tenantId = null): void
            {
                if (! $this->failed && $recipient->id === $this->failFor) {
                    $this->failed = true;

                    throw new RuntimeException('mail transport down');
                }

                $this->inner->send($recipient, $notification, $tenantId);
            }

            public function notificationModel(): string
            {
                return $this->inner->notificationModel();
            }
        });

        $this->at(5);
        $this->check(0);
        $this->assertSame(1, $this->notices($owner, 'stuck'));
        $this->assertSame(0, $this->notices($second, 'stuck'));

        $this->check(1);
        $this->check(0);

        $this->assertSame(1, $this->notices($owner, 'stuck'));
        $this->assertSame(1, $this->notices($second, 'stuck'));
    }

    public function test_a_corrected_deadline_alerts_again_while_an_unchanged_one_does_not(): void
    {
        [$tenantId, $reporter, $owner] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'dl-corrected');

        $this->at(5);
        $this->check(1);
        $this->check(0);

        $reporter->outages = [new AuthorityOutage($this->base->addHour(), $this->base->addHours(2))];
        $this->at(6);
        $this->check(1);
        $this->check(0);
        $this->assertSame(2, $this->notices($owner, 'stuck'));

        $reporter->outages = [new AuthorityOutage($this->base->addHour(), $this->base->addHours(4))];
        $this->at(9);
        $this->check(1);
        $this->check(0);
        $this->assertSame(3, $this->notices($owner, 'stuck'));
        $this->assertSame(3, DB::table('invoicing_own_deadline_alerts')->where('level', 'stuck')->count());
    }

    public function test_an_open_outage_suspends_the_report_even_when_another_outage_has_already_ended(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'dl-mixed');
        $reporter->outages = [
            new AuthorityOutage($this->base->addHour(), $this->base->addHours(2)),
            new AuthorityOutage($this->base->addHours(26), null),
        ];

        $this->at(30);
        $this->check(0);
        $this->assertFalse($this->blocked($tenantId));

        $reporter->outages = [
            new AuthorityOutage($this->base->addHour(), $this->base->addHours(2)),
            new AuthorityOutage($this->base->addHours(26), $this->base->addHours(28)),
        ];
        $this->check(0);
        $this->assertFalse($this->blocked($tenantId));

        $this->at(32);
        $this->check(1);

        $this->at(52);
        $this->check(1);
        $this->assertTrue($this->blocked($tenantId));
    }

    public function test_an_outage_of_another_tenant_never_suspends_this_tenants_report(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'dl-foreign-outage');
        $reporter->outages = [new AuthorityOutage($this->base->addHour(), null, $tenantId + 1000)];

        $this->at(25);
        $this->check(1);

        $this->assertTrue($this->blocked($tenantId));
    }

    public function test_a_platform_wide_outage_suspends_every_tenant(): void
    {
        [$tenantId, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantId, 'dl-platform-outage');
        $reporter->outages = [new AuthorityOutage($this->base->addHour(), null, null)];

        $this->at(25);
        $this->check(0);

        $this->assertFalse($this->blocked($tenantId));
    }

    public function test_an_alert_cannot_point_at_the_report_of_another_tenant(): void
    {
        [$tenantA, $reporter] = $this->reportingTenant();
        $this->issueInvoice($tenantA, 'dl-fk-a');
        [$tenantB] = $this->readyTenant('FT', [new StubCountryProfile('HU', $reporter)]);
        $reportId = (int) DB::table('invoicing_own_tax_reports')->where('tenant_id', $tenantA)->value('id');

        $this->expectException(QueryException::class);

        DB::table('invoicing_own_deadline_alerts')->insert([
            'tenant_id' => $tenantB,
            'report_id' => $reportId,
            'level' => 'stuck',
            'clock_started_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_a_blocked_tenant_can_still_issue_a_modification(): void
    {
        [$tenantId] = $this->reportingTenant();
        $original = $this->issueInvoice($tenantId, 'dl-mod-original');
        $this->at(25);
        $this->check(1);
        $this->assertTrue($this->blocked($tenantId));

        $this->assertTrue($this->ownProvider()->supportsOperation(InvoiceOperation::Modification));
        $this->assertSame(1, OwnDocument::query()->count());
        $this->assertSame(InvoiceStatus::Issued, $original->status);
    }

    public function test_an_operation_key_of_another_tenant_never_bypasses_the_entitlement_or_the_block(): void
    {
        [$tenantA] = $this->reportingTenant();
        $this->issueInvoice($tenantA, 'shared-key');
        [$tenantB] = $this->readyTenant('FT', [new StubCountryProfile('HU', new ScriptedTaxAuthorityReporter)]);
        $credentials = new InvoiceProviderCredentials('own', []);
        $entitlements = $this->app->make(Entitlements::class);
        $entitlements->disableModuleForTenant($tenantB, OwnIssuanceGate::MODULE);
        $entitlements->forget($tenantB);
        $invoice = $this->invoiceData(id: $this->insertInvoiceRow($tenantB, 'shared-key'), tenantId: $tenantB);

        try {
            $this->ownProvider()->issue($invoice, $credentials, 'shared-key');
            $this->fail('Another tenant\'s document must not short-circuit the entitlement check.');
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame('package_not_entitled', $rejection->reason);
        }

        $entitlements->enableModuleForTenant($tenantB, OwnIssuanceGate::MODULE);
        $entitlements->forget($tenantB);
        DB::table('invoicing_own_settings')->where('tenant_id', $tenantB)->update(['issuance_blocked_at' => now(), 'issuance_block_reason' => 'reporting_overdue']);

        try {
            $this->ownProvider()->issue($invoice, $credentials, 'shared-key');
            $this->fail('Another tenant\'s document must not short-circuit the block.');
        } catch (InvoiceProviderRejected $rejection) {
            $this->assertSame('issuance_blocked', $rejection->reason);
        }

        $this->assertSame(1, OwnDocument::query()->withoutGlobalScopes()->where('operation_key', 'shared-key')->count());
    }

    private function at(int $hours): void
    {
        $this->travelTo($this->base->addHours($hours));
    }

    private function check(int $raised): void
    {
        $pending = $this->artisan(CheckReportingDeadlines::NAME);
        $this->assertInstanceOf(PendingCommand::class, $pending);
        $pending->expectsOutputToContain(sprintf('Deadline alerts raised: %d.', $raised))->assertSuccessful();
    }

    private function blocked(int $tenantId): bool
    {
        return OwnInvoicingSetting::query()->where('tenant_id', $tenantId)->whereNotNull('issuance_blocked_at')->exists();
    }

    private function notices(User $owner, ?string $level = null): int
    {
        $query = DB::table('core_notifications')->where('notifiable_id', $owner->id)->where('data', 'like', '%invoicing-own.reporting.%');

        if ($level !== null) {
            $query->where('data', 'like', '%invoicing-own.reporting.'.$level.'%');
        }

        return $query->count();
    }
}
