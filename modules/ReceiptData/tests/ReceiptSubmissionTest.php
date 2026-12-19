<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Tests;

use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureChangeGuard;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantOwners;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserSettingsDirectory;
use FountainTrade\Pos\Contracts\SaleData;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\Pos\Contracts\SubmittedDayLookup;
use FountainTrade\ReceiptData\Console\CheckReceiptDeadlinesCommand;
use FountainTrade\ReceiptData\Console\ProcessDueReceiptSubmissionsCommand;
use FountainTrade\ReceiptData\Console\ProductionReadinessCommand;
use FountainTrade\ReceiptData\Console\ResolveReceiptConflictCommand;
use FountainTrade\ReceiptData\Console\VerifySubmittedReceiptDaysCommand;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use FountainTrade\ReceiptData\Contracts\ReceiptDataSubmissions;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionBlocked;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionStatus;
use FountainTrade\ReceiptData\Jobs\SubmitReceiptData;
use FountainTrade\ReceiptData\Models\ReceiptSubmission;
use FountainTrade\ReceiptData\Services\BudapestCalendarDay;
use FountainTrade\ReceiptData\Services\BuildReceiptDataPreview;
use FountainTrade\ReceiptData\Services\BuildReceiptDataReport;
use FountainTrade\ReceiptData\Services\NavReceiptEndpoint;
use FountainTrade\ReceiptData\Services\NavVatCategoryMappings;
use FountainTrade\ReceiptData\Services\ReceiptDataCredentials;
use FountainTrade\ReceiptData\Services\ReceiptProductionFlagGuard;
use FountainTrade\ReceiptData\Services\ReceiptSubmissionRunner;
use FountainTrade\ReceiptData\Services\ReceiptSubmissionService;
use FountainTrade\ReceiptData\Services\ReceiptSubmittedDays;
use FountainTrade\ReceiptData\Tests\Concerns\InteractsWithReceiptDataTenants;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use ReflectionMethod;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\SeedsCoreVatReferenceData;
use Tests\TestCase;

final class ReceiptSubmissionTest extends TestCase
{
    use InteractsWithReceiptDataTenants;
    use RefreshDatabase;
    use SeedsCoreVatReferenceData;

    private const string DAY = '2026-12-01';

    private int $tenantId;

    private User $owner;

    private int $locationId;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->enableFeature('receipt-data.enyugta');
        $this->enableFeature('receipt-data.enyugta-submission');
        $this->seedCoreVatReferenceData();
        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->locationId = $this->createLocation($this->tenantId);
        $this->actAsTenant($this->tenantId);
        $this->mapRate($this->tenantId, 'standard', 'A');
        $this->saveCredentials();
    }

    public function test_a_cash_sale_is_reported_with_the_cash_rounded_amount_that_was_actually_paid(): void
    {
        $this->sellOn(self::DAY, [['1003', 'standard']], 'cash', '2000')->assertJsonPath('sale.gross_total', 1274);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        $report = $this->reports()->forDate($this->day());
        $preview = $this->app->make(BuildReceiptDataPreview::class)->forDate($this->day());

        $this->assertSame(1275, $report->totalMinor);
        $this->assertSame([['vat' => 'A', 'sale_minor' => 1275, 'modifying_minor' => 0]], $report->categories);
        $this->assertSame('FT-000001', $report->serialNumber);
        $this->assertSame(1, $report->saleDocumentCount);
        $this->assertSame(0, $report->modifyingDocumentCount);
        $this->assertSame(1274, $preview->totalGrossMinor);
        $this->assertSame(1, $preview->totalRoundingMinor);
        $this->assertSame(1275, $preview->totalSettledMinor);
        $this->assertSame(1, $preview->vatCategories[0]['sale_rounding_minor']);
        $this->assertSame(1275, $preview->vatCategories[0]['sale_settled_minor']);
        $this->assertSame(1274, $preview->vatCategories[0]['sale_gross_minor']);
        $this->assertSame(1274, $preview->vatCategories[0]['sale_net_minor'] + $preview->vatCategories[0]['sale_vat_minor']);
    }

    public function test_a_card_sale_is_reported_with_the_exact_gross_without_rounding(): void
    {
        $this->sellOn(self::DAY, [['1003', 'standard']], 'card')->assertJsonPath('sale.gross_total', 1274);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        $report = $this->reports()->forDate($this->day());
        $preview = $this->app->make(BuildReceiptDataPreview::class)->forDate($this->day());

        $this->assertSame(1274, $report->totalMinor);
        $this->assertSame(0, $preview->totalRoundingMinor);
        $this->assertSame($preview->totalGrossMinor, $preview->totalSettledMinor);
    }

    public function test_the_cash_rounding_of_a_document_goes_to_its_largest_category_and_the_total_still_matches(): void
    {
        $this->mapRate($this->tenantId, 'reduced_2', 'C');
        $this->sellOn(self::DAY, [['1002', 'standard'], ['10', 'reduced_2']], 'cash', '2000')->assertJsonPath('sale.gross_total', 1284);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        $report = $this->reports()->forDate($this->day());
        $categories = array_column($report->categories, null, 'vat');

        $this->assertSame(1274, $categories['A']['sale_minor']);
        $this->assertSame(11, $categories['C']['sale_minor']);
        $this->assertSame(1285, $report->totalMinor);
        $this->assertSame(
            $report->totalMinor,
            array_sum(array_map(static fn (array $row): int => $row['sale_minor'] + $row['modifying_minor'], $report->categories)),
        );
    }

    public function test_a_tiny_two_rate_cash_sale_is_rounded_without_making_a_category_negative(): void
    {
        $this->mapRate($this->tenantId, 'reduced_2', 'C');
        $this->sellOn(self::DAY, [['1', 'standard'], ['1', 'reduced_2']], 'cash', '10')->assertJsonPath('sale.gross_total', 2);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        $report = $this->reports()->forDate($this->day());
        $categories = array_column($report->categories, null, 'vat');

        $this->assertSame(0, $categories['A']['sale_minor']);
        $this->assertSame(0, $categories['C']['sale_minor']);
        $this->assertSame(0, $report->totalMinor);
    }

    public function test_a_cash_refund_of_a_cash_sale_nets_to_zero(): void
    {
        $this->refundCashSaleWith('cash');

        $report = $this->reports()->forDate($this->day());

        $this->assertSame(130, $report->categories[0]['sale_minor']);
        $this->assertSame(-130, $report->categories[0]['modifying_minor']);
        $this->assertSame(0, $report->totalMinor);
        $this->assertSame(1, $report->modifyingDocumentCount);
    }

    public function test_a_card_refund_of_a_cash_sale_keeps_the_rounding_difference_recorded_by_the_pos(): void
    {
        $this->refundCashSaleWith('card');

        $report = $this->reports()->forDate($this->day());

        $this->assertSame(0, (int) DB::table('pos_returns')->value('rounding_total'));
        $this->assertSame(130, $report->categories[0]['sale_minor']);
        $this->assertSame(-128, $report->categories[0]['modifying_minor']);
        $this->assertSame(2, $report->totalMinor);
    }

    public function test_the_report_follows_the_rounding_the_pos_recorded_not_a_derived_one(): void
    {
        $this->sellOn(self::DAY, [['101', 'standard']], 'cash', '200')->assertJsonPath('sale.rounding_total', 2);
        DB::table('pos_sales')->update(['rounding_total' => 0]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        $this->assertSame(128, $this->reports()->forDate($this->day())->totalMinor);
    }

    public function test_a_production_report_fails_closed_until_the_pos_cash_rounding_is_confirmed(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $this->enableProduction();
        config(['receipt-data.pos_cash_rounding_ready' => false]);
        Http::fake();

        $this->assertBlocked(['pos_cash_rounding_missing'], fn () => $this->reports()->forDate($this->day()));
        $this->assertBlockedSubmit(['pos_cash_rounding_missing']);
        Http::assertNothingSent();

        $this->disableProductionFlag();
        $this->assertSame(100 + 27, $this->reports()->forDate($this->day())->totalMinor);
    }

    public function test_the_readiness_command_reports_every_precondition_without_calling_nav(): void
    {
        Http::fake();

        $this->command(ProductionReadinessCommand::NAME, ['tenant' => $this->tenantId])
            ->expectsOutputToContain('pos_cash_rounding: MISSING')
            ->expectsOutputToContain('production_credentials: MISSING')
            ->expectsOutputToContain('NOT READY')
            ->assertFailed();

        $this->saveProductionCredentials();
        config(['receipt-data.pos_cash_rounding_ready' => true]);

        $this->command(ProductionReadinessCommand::NAME, ['tenant' => $this->tenantId])
            ->expectsOutputToContain('pos_cash_rounding: OK')
            ->expectsOutputToContain('production_switch: MISSING')
            ->expectsOutputToContain('production_flag: MISSING')
            ->expectsOutputToContain('The preconditions are met')
            ->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_a_production_submission_uses_the_production_host_and_only_the_production_credentials(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $this->enableProduction();
        $this->saveProductionCredentials();
        Http::fake($this->navResponses(create: [Http::response($this->success('12345678_20261201_5'))]));

        $submission = $this->system()->submitAsSystem($this->day());

        $this->assertSame(NavEnvironment::Production, $submission->environment);
        $this->assertSame(ReceiptSubmissionStatus::Submitted, $submission->status);
        $this->assertSame('production', DB::table('receipt_data_submissions')->value('environment'));
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://receipt-if.enyugta.nav.gov.hu/v1/receipt/create');
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://receipt-if.enyugta.nav.gov.hu/v1/auth/token'
            && str_contains($request->body(), '<auth:login>production-user</auth:login>'));
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'bv-receipt-if'));
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->body(), 'sandbox-user'));
    }

    public function test_sandbox_credentials_are_never_used_for_production(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $this->enableProduction();
        Http::fake();

        $submission = $this->system()->submitAsSystem($this->day());

        $this->assertSame(ReceiptSubmissionStatus::Failed, $submission->status);
        $this->assertSame('credentials_missing', $submission->errorCode);
        Http::assertNothingSent();
    }

    public function test_an_environment_switch_never_discards_an_uncertain_outcome_even_after_the_lease_expired(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Queue::fake();
        $this->system()->submitAsSystem($this->day());
        $id = (int) ReceiptSubmission::query()->value('id');
        DB::table('receipt_data_submissions')->where('id', $id)->update([
            'status' => ReceiptSubmissionStatus::Submitting->value,
            'attempts' => 1,
            'outcome_uncertain' => true,
            'last_request_id' => '11111111-1111-4111-8111-111111111111',
            'locked_until' => now()->subMinutes(10),
        ]);
        $this->enableProduction();
        $this->saveProductionCredentials();

        $this->assertBlockedSubmit(['submission_outcome_unreconciled']);

        $row = DB::table('receipt_data_submissions')->where('id', $id)->first();
        $this->assertNotNull($row);
        $this->assertSame('sandbox', $row->environment);
        $this->assertSame('submitting', $row->status);
        $this->assertSame(1, (int) $row->outcome_uncertain);
        $this->assertSame('11111111-1111-4111-8111-111111111111', $row->last_request_id);

        DB::table('receipt_data_submissions')->where('id', $id)->update(['status' => ReceiptSubmissionStatus::RetryScheduled->value, 'locked_until' => null]);

        $this->assertBlockedSubmit(['submission_outcome_unreconciled']);
    }

    public function test_the_submission_lifecycle_is_audited_without_secrets(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->success('12345678_20261201_5'))]));

        $this->submissions()->submit($this->day(), $this->owner->id);

        $queued = $this->auditContext('receipt_data.submission.queued');
        $submitted = $this->auditContext('receipt_data.submission.submitted');
        $this->assertSame('2026-12-01', $queued['applicable_date']);
        $this->assertSame('sandbox', $queued['environment']);
        $this->assertSame($this->owner->id, $queued['requested_by']);
        $this->assertNull($queued['replaced']);
        $this->assertSame('12345678_20261201_5', $submitted['nav_receipt_id']);
        $this->assertNotNull($submitted['request_id']);
        $this->assertStringNotContainsString('sandbox-password', (string) DB::table('core_audit_logs')->where('action', 'like', 'receipt_data.submission.%')->get()->toJson());
    }

    public function test_a_rejection_is_audited_notified_and_the_manual_retry_keeps_the_previous_request_id(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [
            Http::response($this->error('EPGP0002'), 200),
            Http::response($this->success('12345678_20261201_5')),
        ]));

        $rejected = $this->system()->submitAsSystem($this->day());

        $failure = $this->auditContext('receipt_data.submission.rejected');
        $this->assertSame('EPGP0002', $failure['error_code']);
        $firstRequestId = $failure['request_id'];
        $this->assertNotNull($firstRequestId);
        $this->assertSame(1, DB::table('core_notifications')->where('notifiable_id', $this->owner->id)->where('data', 'like', '%receipt_data.submission.rejected%')->count());

        $this->submissions()->retry($rejected->id, $this->owner->id);

        $replaced = DB::table('core_audit_logs')->where('action', 'receipt_data.submission.queued')->orderByDesc('id')->first();
        $this->assertNotNull($replaced);
        $context = json_decode((string) $replaced->context, true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($context['manual_retry']);
        $this->assertSame($firstRequestId, $context['replaced']['previous_request_id']);
        $this->assertSame('EPGP0002', $context['replaced']['previous_error_code']);
    }

    public function test_a_failing_delivery_to_one_owner_does_not_stop_the_others_and_a_transient_failure_is_retried(): void
    {
        $second = User::factory()->create();
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $this->deliverNoticesTo([$this->owner, $second], alwaysFailFor: $this->owner->id, failOnceFor: $second->id);
        Http::fake($this->navResponses(create: [Http::response($this->error('EPGP0002'), 200)]));

        $this->system()->submitAsSystem($this->day());

        $this->assertSame(0, $this->failureNotices($this->owner->id));
        $this->assertSame(1, $this->failureNotices($second->id));
    }

    public function test_a_failing_audit_write_neither_breaks_the_submission_nor_suppresses_the_owner_notice(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $this->app->extend(AuditLog::class, static fn (AuditLog $audit): AuditLog => new class($audit) implements AuditLog
        {
            public function __construct(private readonly AuditLog $inner) {}

            public function record(AuditEntry $entry): void
            {
                if (str_starts_with($entry->action, 'receipt_data.submission.')) {
                    throw new RuntimeException('Audit is unavailable.');
                }

                $this->inner->record($entry);
            }

            public function recent(?int $tenantId = null, int $limit = 50): array
            {
                return $this->inner->recent($tenantId, $limit);
            }
        });
        Http::fake($this->navResponses(create: [Http::response($this->error('EPGP0002'), 200)]));

        $submission = $this->system()->submitAsSystem($this->day());

        $this->assertSame(ReceiptSubmissionStatus::Rejected, $submission->status);
        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'like', 'receipt_data.submission.%')->count());
        $this->assertSame(1, $this->failureNotices($this->owner->id));
    }

    public function test_a_failed_and_a_conflicting_submission_also_notify_the_owners(): void
    {
        DB::table('invoicing_nav_technical_user_settings')->delete();
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        $failed = $this->system()->submitAsSystem($this->day());

        $this->assertSame(ReceiptSubmissionStatus::Failed, $failed->status);
        $this->assertSame(1, DB::table('core_notifications')->where('notifiable_id', $this->owner->id)->where('data', 'like', '%receipt_data.submission.failed%')->count());

        DB::table('receipt_data_submissions')->delete();
        DB::table('core_notifications')->delete();
        $this->saveCredentials();
        Http::fake($this->navResponses(
            create: [Http::response('', 503)],
            list: [Http::response($this->listWith('12345678_20261201_9', 'FT-000001', 1, 0, 999))],
        ));
        $queued = $this->system()->submitAsSystem($this->day());
        $this->travelTo(now()->addMinutes(2));
        $this->runner()->run($queued->id);

        $this->assertSame(ReceiptSubmissionStatus::Conflict, $this->submissions()->find($queued->id)?->status);
        $this->assertSame(1, DB::table('core_notifications')->where('notifiable_id', $this->owner->id)->where('data', 'like', '%receipt_data.submission.conflict%')->count());
    }

    public function test_the_previous_state_of_a_requeued_day_is_read_under_the_row_lock(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->error('EPGP0002'), 200)]));
        $rejected = $this->system()->submitAsSystem($this->day());

        $reads = [];
        DB::listen(static function ($query) use (&$reads): void {
            if (str_starts_with($query->sql, 'select') && str_contains($query->sql, 'receipt_data_submissions')) {
                $reads[] = $query->sql;
            }
        });
        $this->submissions()->retry($rejected->id, $this->owner->id);

        $firstRead = collect($reads)->first(static fn (string $sql): bool => str_contains($sql, 'applicable_date'));
        $this->assertNotNull($firstRead);
        $this->assertStringContainsString('for update', strtolower($firstRead));
    }

    public function test_a_production_accepted_day_counts_as_submitted_for_the_pos_and_nothing_else_does(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $lookup = $this->app->make(SubmittedDayLookup::class);
        $noon = CarbonImmutable::parse(self::DAY.' 12:00:00', 'Europe/Budapest');

        $this->assertInstanceOf(ReceiptSubmittedDays::class, $lookup);
        $this->assertFalse($lookup->isSubmitted($this->locationId, $noon));

        Http::fake($this->navResponses(create: [Http::response($this->success('12345678_20261201_5'))]));
        $this->system()->submitAsSystem($this->day());
        $this->assertSame('sandbox', DB::table('receipt_data_submissions')->value('environment'));
        $this->assertFalse($lookup->isSubmitted($this->locationId, $noon));

        DB::table('receipt_data_submissions')->update(['environment' => 'production', 'status' => 'submitted']);
        $this->assertTrue($lookup->isSubmitted($this->locationId, $noon));
        $this->assertTrue($lookup->isSubmitted($this->locationId, CarbonImmutable::parse(self::DAY.' 00:00:00', 'Europe/Budapest')));
        $this->assertTrue($lookup->isSubmitted($this->locationId, CarbonImmutable::parse(self::DAY.' 23:59:59', 'Europe/Budapest')->setTimezone('UTC')));
        $this->assertFalse($lookup->isSubmitted($this->locationId, $noon->subDay()));
        $this->assertFalse($lookup->isSubmitted($this->locationId, $noon->addDay()));

        DB::table('receipt_data_submissions')->update(['status' => 'needs_correction']);
        $this->assertTrue($lookup->isSubmitted($this->locationId, $noon));

        foreach (['queued', 'submitting', 'retry_scheduled', 'rejected', 'failed', 'conflict'] as $status) {
            DB::table('receipt_data_submissions')->update(['status' => $status]);
            $this->assertFalse($lookup->isSubmitted($this->locationId, $noon), $status);
        }
    }

    public function test_the_pos_refuses_a_sale_on_a_day_accepted_by_nav_in_production(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->success('12345678_20261201_5'))]));
        $this->system()->submitAsSystem($this->day());

        $this->sellOn(self::DAY, [['100', 'standard']]);

        DB::table('receipt_data_submissions')->update(['environment' => 'production', 'status' => 'submitted']);
        $this->postJsonOn(self::DAY, route('pos.store'), [
            'location_id' => $this->locationId,
            'customer_id' => null,
            'payment_method' => 'card',
            'cash_received' => null,
            'note' => null,
            'lines' => [['product_sku' => null, 'description' => 'Manual line', 'quantity' => '1', 'unit_price' => '100', 'vat_rate_code' => 'standard']],
        ])->assertUnprocessable()->assertJsonValidationErrors('sale');

        $this->assertSame(2, $this->posSaleCount());
    }

    public function test_the_submitted_day_lookup_is_tenant_scoped(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->success('12345678_20261201_5'))]));
        $this->system()->submitAsSystem($this->day());
        DB::table('receipt_data_submissions')->update(['environment' => 'production', 'status' => 'submitted']);
        $noon = CarbonImmutable::parse(self::DAY.' 12:00:00', 'Europe/Budapest');
        $lookup = $this->app->make(SubmittedDayLookup::class);

        [$otherTenantId] = $this->tenantWithMember();
        $this->actAsTenant($otherTenantId);

        $this->assertFalse($lookup->isSubmitted($this->locationId, $noon));
    }

    public function test_a_server_error_with_an_unlisted_code_is_retried_not_rejected(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->error('EPGP9999'), 503)]));

        $submission = $this->system()->submitAsSystem($this->day());

        $this->assertSame(ReceiptSubmissionStatus::RetryScheduled, $submission->status);
        $this->assertSame('EPGP9999', $this->auditContext('receipt_data.submission.retry_scheduled')['error_code']);
        $this->assertSame(0, DB::table('core_notifications')->where('notifiable_id', $this->owner->id)->where('data', 'like', '%receipt_data.submission.%')->count());
    }

    public function test_a_running_sandbox_attempt_blocks_the_production_submission_of_the_same_day(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $blocked = null;
        $fake = $this->navResponses();
        $fake['*/receipt/create'] = function () use (&$blocked) {
            $this->enableProduction();
            $this->saveProductionCredentials();

            try {
                $this->system()->submitAsSystem($this->day());
            } catch (ReceiptSubmissionBlocked $exception) {
                $blocked = $exception->requirements;
            }

            return Http::response($this->success('12345678_20261201_5'));
        };
        Http::fake($fake);

        $submission = $this->system()->submitAsSystem($this->day());

        $this->assertSame(['submission_in_progress'], $blocked);
        $this->assertSame(NavEnvironment::Sandbox, $submission->environment);
        $this->assertSame(ReceiptSubmissionStatus::Submitted, $submission->status);
        $this->assertSame('12345678_20261201_5', $submission->navReceiptId);
    }

    public function test_the_result_of_a_superseded_attempt_does_not_overwrite_the_requeued_submission(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $fake = $this->navResponses();
        $fake['*/receipt/create'] = function () {
            DB::table('receipt_data_submissions')->update([
                'status' => ReceiptSubmissionStatus::Queued->value,
                'environment' => NavEnvironment::Production->value,
                'attempts' => 0,
                'locked_until' => null,
                'last_request_id' => null,
                'outcome_uncertain' => false,
            ]);

            return Http::response($this->success('12345678_20261201_5'));
        };
        Http::fake($fake);

        $this->system()->submitAsSystem($this->day());

        $row = DB::table('receipt_data_submissions')->first();
        $this->assertNotNull($row);
        $this->assertSame('queued', $row->status);
        $this->assertSame('production', $row->environment);
        $this->assertNull($row->nav_receipt_id);
        $this->assertNull($row->submitted_at);
    }

    public function test_a_sandbox_trial_of_a_day_is_replaced_by_the_production_submission_but_never_the_other_way_around(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [
            Http::response($this->success('12345678_20261201_5')),
            Http::response($this->success('12345678_20261201_9')),
        ]));

        $sandbox = $this->system()->submitAsSystem($this->day());
        $this->assertSame(NavEnvironment::Sandbox, $sandbox->environment);
        $this->assertSame('12345678_20261201_5', $sandbox->navReceiptId);

        $this->enableProduction();
        $this->saveProductionCredentials();
        $production = $this->system()->submitAsSystem($this->day());

        $this->assertSame($sandbox->id, $production->id);
        $this->assertSame(NavEnvironment::Production, $production->environment);
        $this->assertSame(ReceiptSubmissionStatus::Submitted, $production->status);
        $this->assertSame('12345678_20261201_9', $production->navReceiptId);
        $this->assertSame(1, DB::table('receipt_data_submissions')->count());

        $this->disableProductionFlag();
        $this->assertBlockedSubmit(['production_submission_exists']);
        $this->assertSame('production', DB::table('receipt_data_submissions')->value('environment'));
    }

    public function test_the_due_sweeper_leaves_production_work_alone_while_production_is_disabled(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $this->enableProduction();
        $this->saveProductionCredentials();
        Queue::fake();
        $submission = $this->system()->submitAsSystem($this->day());
        Queue::assertPushed(SubmitReceiptData::class, 1);

        ReceiptSubmission::query()->whereKey($submission->id)->update([
            'status' => ReceiptSubmissionStatus::RetryScheduled->value,
            'next_attempt_at' => now()->subMinute(),
        ]);
        $this->disableProductionFlag();
        $this->command(ProcessDueReceiptSubmissionsCommand::NAME)->assertSuccessful();
        Queue::assertPushed(SubmitReceiptData::class, 1);

        $this->enableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE);
        $this->command(ProcessDueReceiptSubmissionsCommand::NAME)->assertSuccessful();
        Queue::assertPushed(SubmitReceiptData::class, 2);
    }

    public function test_production_credentials_are_stored_encrypted_separately_and_audited_without_secrets(): void
    {
        $sandbox = $this->app->make(ReceiptDataCredentials::class)->for(NavEnvironment::Sandbox);
        $this->assertNull($this->app->make(ReceiptDataCredentials::class)->for(NavEnvironment::Production));

        $this->saveProductionCredentials();

        $credentials = $this->app->make(ReceiptDataCredentials::class);
        $this->assertSame('production-user', $credentials->for(NavEnvironment::Production)?->secret('login'));
        $this->assertSame($sandbox?->secret('login'), $credentials->for(NavEnvironment::Sandbox)?->secret('login'));
        $this->assertSame('sandbox-user', $credentials->for(NavEnvironment::Sandbox)?->secret('login'));

        $stored = (string) DB::table('receipt_data_production_credentials')->value('credentials');
        $this->assertStringNotContainsString('production-password', $stored);
        $this->assertStringNotContainsString('production-user', $stored);

        $audit = json_encode($this->app->make(AuditLog::class)->recent($this->tenantId), JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('receipt_data.production_credentials.saved', $audit);
        $this->assertStringNotContainsString('production-password', $audit);
        $this->assertStringNotContainsString('production-signing-key', $audit);

        $this->expectException(InvalidArgumentException::class);
        $credentials->saveProduction(['login' => 'x']);
    }

    public function test_the_production_credentials_command_asks_for_the_secrets_and_refuses_a_non_interactive_run(): void
    {
        $this->command('ft:receipt-data:production-credentials', ['tenant' => $this->tenantId, '--no-interaction' => true])->assertExitCode(2);
        $this->assertSame(0, DB::table('receipt_data_production_credentials')->count());

        $this->command('ft:receipt-data:production-credentials', ['tenant' => $this->tenantId])
            ->expectsQuestion('login', 'production-user')
            ->expectsQuestion('password', 'production-password')
            ->expectsQuestion('tax_number', '12345678-1-42')
            ->expectsQuestion('signing_key', 'production-signing-key')
            ->expectsQuestion('exchange_key', 'abcdefghijklmnop')
            ->assertSuccessful();

        $this->assertSame(1, DB::table('receipt_data_production_credentials')->where('tenant_id', $this->tenantId)->count());
    }

    public function test_an_unaccepted_day_near_the_three_day_deadline_alerts_the_owner_once_per_level(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 08:00:00', 'Europe/Budapest'));
        $this->enableProduction();
        $this->saveProductionCredentials();
        $this->sellOn(self::DAY, [['100', 'standard']]);

        $this->travelTo(CarbonImmutable::parse('2026-12-02 09:00:00', 'Europe/Budapest'));
        $this->command(CheckReceiptDeadlinesCommand::NAME)->expectsOutputToContain('Raised 0 deadline alert(s).')->assertSuccessful();
        $this->assertSame(0, $this->deadlineNotifications());

        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $this->command(CheckReceiptDeadlinesCommand::NAME)->expectsOutputToContain('Raised 1 deadline alert(s).')->assertSuccessful();
        $this->command(CheckReceiptDeadlinesCommand::NAME)->expectsOutputToContain('Raised 0 deadline alert(s).')->assertSuccessful();
        $this->assertSame(1, $this->deadlineNotifications('due_soon'));

        $this->travelTo(CarbonImmutable::parse('2026-12-04 09:00:00', 'Europe/Budapest'));
        $this->command(CheckReceiptDeadlinesCommand::NAME)->expectsOutputToContain('Raised 0 deadline alert(s).')->assertSuccessful();

        $this->travelTo(CarbonImmutable::parse('2026-12-05 09:00:00', 'Europe/Budapest'));
        $this->command(CheckReceiptDeadlinesCommand::NAME)->expectsOutputToContain('Raised 1 deadline alert(s).')->assertSuccessful();
        $this->command(CheckReceiptDeadlinesCommand::NAME)->expectsOutputToContain('Raised 0 deadline alert(s).')->assertSuccessful();

        $this->assertSame(1, $this->deadlineNotifications('overdue'));
        $this->assertSame(2, $this->deadlineNotifications());
        $this->assertSame(2, DB::table('receipt_data_deadline_alerts')->where('tenant_id', $this->tenantId)->count());
        $this->assertSame(['2026-12-01', '2026-12-01'], array_map(static fn (string $date): string => substr($date, 0, 10), DB::table('receipt_data_deadline_alerts')->orderBy('id')->pluck('applicable_date')->all()));
    }

    public function test_a_deadline_alert_whose_notice_failed_is_raised_again_by_the_next_check(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 08:00:00', 'Europe/Budapest'));
        $this->enableProduction();
        $this->saveProductionCredentials();
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        $this->app->extend(AuditLog::class, static fn (AuditLog $audit): AuditLog => new class($audit) implements AuditLog
        {
            private bool $failed = false;

            public function __construct(private readonly AuditLog $inner) {}

            public function record(AuditEntry $entry): void
            {
                if (! $this->failed && str_starts_with($entry->action, 'receipt_data.deadline.')) {
                    $this->failed = true;

                    throw new RuntimeException('Audit is unavailable.');
                }

                $this->inner->record($entry);
            }

            public function recent(?int $tenantId = null, int $limit = 50): array
            {
                return $this->inner->recent($tenantId, $limit);
            }
        });

        $this->command(CheckReceiptDeadlinesCommand::NAME)->expectsOutputToContain('Raised 0 deadline alert(s).')->assertSuccessful();
        $this->assertSame(0, $this->deadlineAlertRows());
        $this->assertSame(0, $this->deadlineNotifications());

        $this->command(CheckReceiptDeadlinesCommand::NAME)->expectsOutputToContain('Raised 1 deadline alert(s).')->assertSuccessful();
        $this->assertSame(1, $this->deadlineAlertRows());
        $this->assertSame(1, $this->deadlineNotifications('due_soon'));
    }

    public function test_an_accepted_production_day_raises_no_deadline_alert_but_a_sandbox_acceptance_does_not_count(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 08:00:00', 'Europe/Budapest'));
        $this->saveProductionCredentials();
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-02 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [
            Http::response($this->success('12345678_20261201_5')),
            Http::response($this->success('12345678_20261201_6')),
        ]));

        $this->assertSame(ReceiptSubmissionStatus::Submitted, $this->system()->submitAsSystem($this->day())->status);
        $this->enableProduction();

        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $this->command(CheckReceiptDeadlinesCommand::NAME)->expectsOutputToContain('Raised 1 deadline alert(s).')->assertSuccessful();

        $this->assertSame(ReceiptSubmissionStatus::Submitted, $this->system()->submitAsSystem($this->day())->status);
        $this->travelTo(CarbonImmutable::parse('2026-12-05 09:00:00', 'Europe/Budapest'));
        $this->command(CheckReceiptDeadlinesCommand::NAME)->expectsOutputToContain('Raised 0 deadline alert(s).')->assertSuccessful();
    }

    public function test_no_deadline_alert_is_raised_while_production_is_disabled_or_for_days_without_documents(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 08:00:00', 'Europe/Budapest'));
        $this->saveProductionCredentials();
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-06 09:00:00', 'Europe/Budapest'));

        $this->command(CheckReceiptDeadlinesCommand::NAME)->expectsOutputToContain('Raised 0 deadline alert(s).')->assertSuccessful();

        $this->enableProduction();
        DB::table('pos_sales')->delete();
        $this->command(CheckReceiptDeadlinesCommand::NAME)->expectsOutputToContain('Raised 0 deadline alert(s).')->assertSuccessful();
        $this->assertSame(0, DB::table('receipt_data_deadline_alerts')->count());
    }

    public function test_a_failing_tenant_does_not_stop_the_deadline_check_of_the_others_and_the_command_fails(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 08:00:00', 'Europe/Budapest'));
        $this->enableProduction();
        $failingTenantId = $this->tenantId;

        [$this->tenantId, $this->owner] = $this->tenantWithMember();
        $this->locationId = $this->createLocation($this->tenantId);
        $this->actAsTenant($this->tenantId);
        $this->mapRate($this->tenantId, 'standard', 'A');
        $this->saveProductionCredentials();
        $this->approveProduction();
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        $this->app->extend(SaleDirectory::class, static fn (SaleDirectory $sales): SaleDirectory => new class($sales, $failingTenantId) implements SaleDirectory
        {
            public function __construct(private readonly SaleDirectory $inner, private readonly int $failingTenantId) {}

            public function find(int|string $id): ?SaleData
            {
                return $this->inner->find($id);
            }

            public function recent(int $limit = 20): array
            {
                return $this->inner->recent($limit);
            }

            public function between(CarbonImmutable $from, CarbonImmutable $to): array
            {
                if (app(TenantContext::class)->currentTenantId() === (string) $this->failingTenantId) {
                    throw new RuntimeException('Sales are unavailable.');
                }

                return $this->inner->between($from, $to);
            }
        });

        $this->command(CheckReceiptDeadlinesCommand::NAME)
            ->expectsOutputToContain('Raised 1 deadline alert(s).')
            ->expectsOutputToContain('The deadline check failed for 1 tenant(s).')
            ->assertFailed();

        $this->assertSame(1, $this->deadlineNotifications('due_soon'));
        $this->assertSame(1, DB::table('receipt_data_deadline_alerts')->where('tenant_id', $this->tenantId)->count());
        $this->assertSame(0, DB::table('receipt_data_deadline_alerts')->where('tenant_id', $failingTenantId)->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('tenant_id', $failingTenantId)->where('action', 'receipt_data.deadline.check_failed')->count());
    }

    public function test_the_deadline_notice_uses_the_recipient_locale_and_falls_back_to_the_tenant_locale(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 08:00:00', 'Europe/Budapest'));
        $this->enableProduction();
        $this->saveProductionCredentials();
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        $this->owner->forceFill(['locale' => 'en'])->save();
        $this->command(CheckReceiptDeadlinesCommand::NAME)->assertSuccessful();
        $this->assertSame('NAV eNyugta report due soon', $this->deadlineNoticeTitle());

        DB::table('core_notifications')->delete();
        DB::table('receipt_data_deadline_alerts')->delete();
        $this->owner->forceFill(['locale' => null])->save();
        $this->command(CheckReceiptDeadlinesCommand::NAME)->assertSuccessful();
        $this->assertSame('Lejáró NAV eNyugta adatszolgáltatás', $this->deadlineNoticeTitle());
    }

    public function test_the_production_flag_without_the_deployment_switch_creates_only_sandbox_submissions_and_the_readiness_command_warns(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $this->saveProductionCredentials();
        $this->enableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE);
        Http::fake($this->navResponses(create: [Http::response($this->success('12345678_20261201_5'))]));

        $submission = $this->system()->submitAsSystem($this->day());

        $this->assertSame(NavEnvironment::Sandbox, $submission->environment);
        $this->assertSame(ReceiptSubmissionStatus::Submitted, $submission->status);
        $this->assertSame(0, ReceiptSubmission::withoutTenantScope()->where('environment', NavEnvironment::Production->value)->count());
        Http::assertNotSent(static fn (Request $request): bool => str_contains($request->url(), 'https://receipt-if.enyugta.nav.gov.hu'));

        $this->command(ProductionReadinessCommand::NAME, ['tenant' => $this->tenantId])
            ->expectsOutputToContain('The production flag is on but the production switch is off')
            ->assertFailed();
    }

    public function test_categories_are_merged_by_the_nav_category_name_and_returns_are_signed_modifying_amounts(): void
    {
        $this->mapRate($this->tenantId, 'reduced_2', 'A');
        $sale = $this->sellOn(self::DAY, [['101', 'standard'], ['10', 'reduced_2']]);
        $this->postJsonOn(self::DAY, route('pos.returns.store', ['sale' => (int) $sale->json('sale.id')]), [
            'refund_method' => 'card',
            'lines' => [['sale_line_id' => (int) $sale->json('sale.lines.0.id'), 'quantity' => '1']],
        ])->assertCreated();
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        $report = $this->reports()->forDate($this->day());

        $this->assertCount(1, $report->categories);
        $this->assertSame('A', $report->categories[0]['vat']);
        $this->assertSame(139, $report->categories[0]['sale_minor']);
        $this->assertSame(-128, $report->categories[0]['modifying_minor']);
        $this->assertSame(11, $report->totalMinor);
        $this->assertSame(1, $report->saleDocumentCount);
        $this->assertSame(1, $report->modifyingDocumentCount);
        $this->assertSame('FT-000001', $report->serialNumber);
    }

    public function test_the_report_total_is_exactly_the_sum_of_its_categories_without_tolerance(): void
    {
        $this->sellOn(self::DAY, [['101', 'standard'], ['101', 'standard'], ['101', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        $report = $this->reports()->forDate($this->day());

        $this->assertSame(
            array_sum(array_map(static fn (array $row): int => $row['sale_minor'] + $row['modifying_minor'], $report->categories)),
            $report->totalMinor,
        );
        $this->assertSame(384, $report->totalMinor);
    }

    public function test_the_current_the_future_and_the_empty_day_cannot_be_submitted(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $this->sellOn('2026-12-03', [['100', 'standard']]);

        $this->assertBlocked(['day_not_closed'], fn () => $this->reports()->forDate(CarbonImmutable::parse('2026-12-03', 'Europe/Budapest')));
        $this->assertBlocked(['future_date', 'nothing_to_report'], fn () => $this->reports()->forDate(CarbonImmutable::parse('2026-12-09', 'Europe/Budapest')));
        $this->assertBlocked(['nothing_to_report'], fn () => $this->reports()->forDate(CarbonImmutable::parse('2026-12-02', 'Europe/Budapest')));

        $this->assertSame(127, $this->reports()->forDate(CarbonImmutable::parse('2026-12-03', 'Europe/Budapest'), true)->totalMinor);
    }

    public function test_legacy_documents_without_a_usable_serial_block_the_report(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        DB::table('pos_sales')->update(['receipt_number' => null]);
        $this->assertBlocked(['receipt_serial_mapping'], fn () => $this->reports()->forDate($this->day()));

        DB::table('pos_sales')->update(['receipt_number' => 'not a serial']);
        $this->assertBlocked(['receipt_serial_mapping'], fn () => $this->reports()->forDate($this->day()));

        DB::table('pos_sales')->update(['receipt_number' => 'FT-000001']);
        $this->sellOn(self::DAY, [['100', 'standard']]);
        DB::table('pos_sales')->where('receipt_number', 'FT-000002')->update(['receipt_number' => 'AB-000002']);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $this->assertBlocked(['receipt_serial_mapping'], fn () => $this->reports()->forDate($this->day()));
    }

    public function test_a_per_device_offline_series_is_accepted_as_one_range_and_mixed_series_still_block(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->sellOn(self::DAY, [['100', 'standard']]);
        DB::table('pos_sales')->where('receipt_number', 'FT-000001')->update(['receipt_number' => 'FT-D01-000017']);
        DB::table('pos_sales')->where('receipt_number', 'FT-000002')->update(['receipt_number' => 'FT-D01-000018']);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        $this->assertSame('FT-D01-000017', $this->reports()->forDate($this->day())->serialNumber);

        DB::table('pos_sales')->where('receipt_number', 'FT-D01-000018')->update(['receipt_number' => 'FT-D02-000003']);
        $this->assertBlocked(['receipt_serial_mapping'], fn () => $this->reports()->forDate($this->day()));

        DB::table('pos_sales')->where('receipt_number', 'FT-D02-000003')->update(['receipt_number' => 'FT-000002']);
        $this->assertBlocked(['receipt_serial_mapping'], fn () => $this->reports()->forDate($this->day()));
    }

    public function test_the_start_serial_is_the_lowest_number_of_the_day_across_sales_and_returns(): void
    {
        $this->sellOn('2026-11-30', [['100', 'standard']]);
        $second = $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->postJsonOn(self::DAY, route('pos.returns.storno', ['sale' => (int) $second->json('sale.id')]), ['refund_method' => 'card'])->assertCreated();
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        $report = $this->reports()->forDate($this->day());

        $this->assertSame('FT-000002', $report->serialNumber);
        $this->assertSame(1, $report->saleDocumentCount);
        $this->assertSame(1, $report->modifyingDocumentCount);
        $this->assertSame(0, $report->totalMinor);
    }

    public function test_a_submission_is_accepted_stored_without_secrets_and_is_idempotent_per_day(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->success('12345678_20261201_5'))]));

        $first = $this->submissions()->submit($this->day(), $this->owner->id);
        $again = $this->submissions()->submit($this->day(), $this->owner->id);

        $this->assertSame(ReceiptSubmissionStatus::Submitted, $first->status);
        $this->assertSame('12345678_20261201_5', $first->navReceiptId);
        $this->assertSame($first->id, $again->id);
        $this->assertSame(ReceiptSubmissionStatus::Submitted, $again->status);
        $this->assertSame(1, $this->requestsTo('/receipt/create'));
        $this->assertSame(1, DB::table('receipt_data_submissions')->count());

        $row = (array) DB::table('receipt_data_submissions')->first();
        $this->assertSame($this->owner->id, (int) $row['requested_by']);
        $this->assertNull($row['error_code']);

        foreach (['sandbox-password', 'sandbox-signing-key', 'sandbox-token', '1234567890123456'] as $secret) {
            $this->assertStringNotContainsString($secret, json_encode($row, JSON_THROW_ON_ERROR));
        }
    }

    public function test_changed_data_after_a_successful_submission_is_blocked_instead_of_resent(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->success('12345678_20261201_5'))]));
        $this->system()->submitAsSystem($this->day());

        $this->sellOn(self::DAY, [['500', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        try {
            $this->system()->submitAsSystem($this->day());
            $this->fail('A submitted day with changed data must not be sent again.');
        } catch (ReceiptSubmissionBlocked $blocked) {
            $this->assertSame(['already_submitted_with_different_data'], $blocked->requirements);
        }

        $this->assertSame(1, $this->requestsTo('/receipt/create'));
    }

    public function test_an_unknown_outcome_is_reconciled_with_nav_before_anything_is_sent_again(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(
            create: [Http::response('', 503)],
            list: [Http::response($this->listWith('12345678_20261201_9', 'FT-000001', 1, 0, 127))],
        ));

        $queued = $this->system()->submitAsSystem($this->day());

        $this->assertSame(ReceiptSubmissionStatus::RetryScheduled, $queued->status);
        $this->assertSame('http_503', $queued->errorCode);
        $this->assertSame(1, $queued->attempts);
        $this->assertTrue(ReceiptSubmission::query()->findOrFail($queued->id)->outcome_uncertain);

        $this->assertNull($this->runner()->run($queued->id));
        $this->assertSame(1, $this->requestsTo('/receipt/create'));

        $this->travelTo(now()->addMinutes(2));
        $this->assertNull($this->runner()->run($queued->id));

        $submission = $this->submissions()->find($queued->id);
        $this->assertSame(ReceiptSubmissionStatus::Submitted, $submission?->status);
        $this->assertSame('12345678_20261201_9', $submission->navReceiptId);
        $this->assertSame(1, $this->requestsTo('/receipt/create'));
        $this->assertSame(1, $this->requestsTo('/receipt/list'));
    }

    public function test_when_nav_does_not_have_the_report_the_retry_sends_it_exactly_once_more(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(
            create: [Http::response('', 503), Http::response($this->success('12345678_20261201_6'))],
            list: [Http::response($this->emptyList())],
        ));

        $queued = $this->system()->submitAsSystem($this->day());
        $this->travelTo(now()->addMinutes(2));
        $this->runner()->run($queued->id);

        $this->assertSame(ReceiptSubmissionStatus::Submitted, $this->submissions()->find($queued->id)?->status);
        $this->assertSame(2, $this->requestsTo('/receipt/create'));
    }

    public function test_a_rejection_after_an_unreconciled_create_is_reconciled_again_instead_of_becoming_final(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(
            create: [Http::response('', 503), Http::response($this->error('EPGX0042'), 400)],
            list: [Http::response($this->emptyList()), Http::response($this->listWith('12345678_20261201_9', 'FT-000001', 1, 0, 127))],
        ));

        $queued = $this->system()->submitAsSystem($this->day());
        $this->travelTo(now()->addMinutes(2));
        $this->runner()->run($queued->id);

        $afterRejection = ReceiptSubmission::query()->findOrFail($queued->id);
        $this->assertSame(ReceiptSubmissionStatus::RetryScheduled, $afterRejection->status);
        $this->assertSame('EPGX0042', $afterRejection->error_code);
        $this->assertTrue($afterRejection->outcome_uncertain);

        $this->travelTo(now()->addDay());
        $this->runner()->run($queued->id);

        $this->assertSame(ReceiptSubmissionStatus::Submitted, $this->submissions()->find($queued->id)?->status);
        $this->assertSame(2, $this->requestsTo('/receipt/create'));
    }

    public function test_a_different_report_at_nav_for_the_same_day_and_serial_stops_the_submission_as_a_conflict(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(
            create: [Http::response('', 503)],
            list: [Http::response($this->listWith('12345678_20261201_9', 'FT-000001', 1, 0, 999))],
        ));

        $queued = $this->system()->submitAsSystem($this->day());
        $this->travelTo(now()->addMinutes(2));
        $this->runner()->run($queued->id);

        $submission = $this->submissions()->find($queued->id);
        $this->assertSame(ReceiptSubmissionStatus::Conflict, $submission?->status);
        $this->assertSame('conflicting_receipt', $submission->errorCode);
        $this->assertSame(1, $this->requestsTo('/receipt/create'));
        $this->assertBlockedSubmit(['conflicting_nav_receipt']);
    }

    public function test_a_rejected_submission_is_not_retried_automatically_but_can_be_retried_manually(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [
            Http::response($this->error('EPGP0002'), 200),
            Http::response($this->success('12345678_20261201_7')),
        ]));

        $rejected = $this->system()->submitAsSystem($this->day());

        $this->assertSame(ReceiptSubmissionStatus::Rejected, $rejected->status);
        $this->assertSame('EPGP0002', $rejected->errorCode);
        $this->assertNull($this->runner()->run($rejected->id));
        $this->assertSame(1, $this->requestsTo('/receipt/create'));

        $retried = $this->submissions()->retry($rejected->id, $this->owner->id);

        $this->assertSame(ReceiptSubmissionStatus::Submitted, $retried?->status);
        $this->assertSame(1, $retried->attempts);
        $this->assertNull($retried->errorCode);
        $this->assertSame(2, $this->requestsTo('/receipt/create'));
        $this->assertNull($this->system()->retryAsSystem(999_999));
    }

    public function test_a_manual_retry_keeps_the_open_day_permission_of_the_original_submission(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $this->sellOn('2026-12-03', [['100', 'standard']]);
        Http::fake($this->navResponses(create: [
            Http::response($this->error('EPGP0002'), 200),
            Http::response($this->success('12345678_20261203_7')),
        ]));
        $today = CarbonImmutable::parse('2026-12-03', 'Europe/Budapest');

        $rejected = $this->system()->submitAsSystem($today, true);

        $this->assertSame(ReceiptSubmissionStatus::Rejected, $rejected->status);
        $this->assertTrue(ReceiptSubmission::query()->findOrFail($rejected->id)->allow_open_day);

        $retried = $this->submissions()->retry($rejected->id, $this->owner->id);

        $this->assertSame(ReceiptSubmissionStatus::Submitted, $retried?->status);
        $this->assertSame(2, $this->requestsTo('/receipt/create'));
    }

    public function test_the_open_day_permission_never_applies_to_the_production_environment(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $this->sellOn('2026-12-03', [['100', 'standard']]);
        $this->enableProduction();
        $this->saveProductionCredentials();
        Http::fake();
        $today = CarbonImmutable::parse('2026-12-03', 'Europe/Budapest');

        $this->assertBlocked(['day_not_closed'], fn () => $this->reports()->forDate($today, true));
        $this->assertBlocked(['day_not_closed'], fn () => $this->system()->submitAsSystem($today, true));
        $this->command('ft:receipt-data:submit', ['tenant' => $this->tenantId, 'date' => '2026-12-03', '--open-day' => true])->assertFailed();
        $this->assertSame(0, DB::table('receipt_data_submissions')->count());
        Http::assertNothingSent();
    }

    public function test_a_report_carries_the_environment_it_was_built_for_and_a_switch_before_saving_is_blocked(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $this->sellOn('2026-12-03', [['100', 'standard']]);
        $today = CarbonImmutable::parse('2026-12-03', 'Europe/Budapest');
        Queue::fake();

        $report = $this->reports()->forDate($today, true);

        $this->assertSame(NavEnvironment::Sandbox, $report->environment);

        $this->enableProduction();
        $this->saveProductionCredentials();
        $enqueue = new ReflectionMethod($this->submissions(), 'enqueue');

        try {
            $enqueue->invoke($this->submissions(), $report, null, false, true);
            $this->fail('The report built for the sandbox must not be saved after the environment changed.');
        } catch (ReceiptSubmissionBlocked $blocked) {
            $this->assertSame(['environment_changed'], $blocked->requirements);
        }

        $this->assertSame(0, DB::table('receipt_data_submissions')->count());
    }

    public function test_a_manual_retry_of_a_regular_submission_does_not_gain_the_open_day_permission(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->error('EPGP0002'), 200)]));

        $rejected = $this->system()->submitAsSystem($this->day());

        $this->assertFalse(ReceiptSubmission::query()->findOrFail($rejected->id)->allow_open_day);

        $this->travelTo(CarbonImmutable::parse('2026-12-01 20:00:00', 'Europe/Budapest'));
        $this->assertBlocked(['day_not_closed'], fn () => $this->system()->retryAsSystem($rejected->id));
    }

    public function test_the_lease_covers_the_worst_case_authentication_and_listing_time_of_one_attempt(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $lockedUntil = null;
        Http::fake([
            '*/receipt/create' => function () use (&$lockedUntil) {
                $lockedUntil = ReceiptSubmission::query()->first()?->locked_until;

                return Http::response($this->success('12345678_20261201_5'));
            },
        ] + $this->navResponses());
        Queue::fake();

        $this->system()->submitAsSystem($this->day());
        $this->runner()->run((int) ReceiptSubmission::query()->value('id'));

        $this->assertNotNull($lockedUntil);
        $this->assertTrue($lockedUntil->equalTo(now()->addSeconds(ReceiptSubmissionRunner::LEASE_SECONDS)));
        $this->assertGreaterThanOrEqual(300, ReceiptSubmissionRunner::LEASE_SECONDS);
    }

    public function test_the_queue_job_has_a_timeout_that_covers_the_worst_case_attempt(): void
    {
        $this->assertGreaterThanOrEqual(130, (new SubmitReceiptData(1, 1))->timeout);
    }

    public function test_a_stale_submission_that_used_all_its_attempts_is_failed_instead_of_claimed_again(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake();
        Queue::fake();
        $this->system()->submitAsSystem($this->day());
        $id = (int) ReceiptSubmission::query()->value('id');
        DB::table('receipt_data_submissions')->where('id', $id)->update([
            'status' => ReceiptSubmissionStatus::Submitting->value,
            'attempts' => ReceiptSubmissionRunner::MAX_ATTEMPTS,
            'outcome_uncertain' => true,
            'locked_until' => now()->subMinute(),
        ]);

        $this->assertNull($this->runner()->run($id));

        $row = DB::table('receipt_data_submissions')->where('id', $id)->first();
        $this->assertNotNull($row);
        $this->assertSame('failed', $row->status);
        $this->assertSame('attempts_exhausted', $row->error_code);
        $this->assertSame(ReceiptSubmissionRunner::MAX_ATTEMPTS, (int) $row->attempts);
        $this->assertSame('attempts_exhausted', $this->auditContext('receipt_data.submission.failed')['error_code']);
        Http::assertNothingSent();
    }

    public function test_an_operator_can_close_a_conflicting_day_with_a_nav_receipt_id_and_it_is_audited(): void
    {
        $id = $this->conflictingSubmission();
        Http::fake();

        $this->command(ResolveReceiptConflictCommand::NAME, ['tenant' => $this->tenantId, 'date' => self::DAY, '--nav-id' => 'invalid'])->assertFailed();
        $this->assertSame('conflict', DB::table('receipt_data_submissions')->where('id', $id)->value('status'));

        $this->command(ResolveReceiptConflictCommand::NAME, ['tenant' => $this->tenantId, 'date' => self::DAY, '--nav-id' => '12345678_20261201_9'])->assertSuccessful();

        $row = DB::table('receipt_data_submissions')->where('id', $id)->first();
        $this->assertNotNull($row);
        $this->assertSame('submitted', $row->status);
        $this->assertSame('12345678_20261201_9', $row->nav_receipt_id);
        $this->assertSame('12345678_20261201_9', $this->auditContext('receipt_data.submission.conflict_accepted')['accepted_nav_id']);
        Http::assertNothingSent();
    }

    public function test_a_nav_receipt_id_of_another_day_or_taxpayer_cannot_close_the_conflict(): void
    {
        $id = $this->conflictingSubmission();
        Http::fake();

        foreach (['12345678_20261202_9', '87654321_20261201_9'] as $foreign) {
            $this->command(ResolveReceiptConflictCommand::NAME, ['tenant' => $this->tenantId, 'date' => self::DAY, '--nav-id' => $foreign])->assertFailed();
            $this->assertSame('conflict', DB::table('receipt_data_submissions')->where('id', $id)->value('status'), $foreign);
        }

        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'receipt_data.submission.conflict_accepted')->count());
    }

    public function test_the_resolve_command_rejects_a_date_that_does_not_exist(): void
    {
        $id = $this->conflictingSubmission();

        foreach (['2026-02-30', '2026-13-01', '2026-12-1'] as $date) {
            $this->command(ResolveReceiptConflictCommand::NAME, ['tenant' => $this->tenantId, 'date' => $date, '--nav-id' => '12345678_20261201_9'])->assertExitCode(2);
        }

        $this->assertSame('conflict', DB::table('receipt_data_submissions')->where('id', $id)->value('status'));
    }

    public function test_a_tenant_without_the_module_or_the_flag_cannot_resolve_a_conflict(): void
    {
        $id = $this->conflictingSubmission();
        Http::fake($this->navResponses(list: [Http::response($this->emptyList())]));

        $this->app->make(Entitlements::class)->disableModuleForTenant($this->tenantId, 'receipt-data');
        $this->command(ResolveReceiptConflictCommand::NAME, ['tenant' => $this->tenantId, 'date' => self::DAY, '--nav-id' => '12345678_20261201_9'])->assertFailed();
        $this->command(ResolveReceiptConflictCommand::NAME, ['tenant' => $this->tenantId, 'date' => self::DAY])->assertFailed();
        $this->assertSame('conflict', DB::table('receipt_data_submissions')->where('id', $id)->value('status'));

        $this->assertSame(0, $this->requestsTo('/receipt/list'));
    }

    public function test_a_tenant_with_the_module_flag_off_cannot_resolve_a_conflict(): void
    {
        $id = $this->conflictingSubmission();
        Http::fake($this->navResponses(list: [Http::response($this->emptyList())]));
        $this->disableFeature('receipt-data.enyugta');

        $this->command(ResolveReceiptConflictCommand::NAME, ['tenant' => $this->tenantId, 'date' => self::DAY, '--nav-id' => '12345678_20261201_9'])->assertFailed();
        $this->command(ResolveReceiptConflictCommand::NAME, ['tenant' => $this->tenantId, 'date' => self::DAY])->assertFailed();

        $this->assertSame('conflict', DB::table('receipt_data_submissions')->where('id', $id)->value('status'));
        $this->assertSame(0, $this->requestsTo('/receipt/list'));
    }

    public function test_re_checking_a_conflict_with_nav_closes_it_when_nav_holds_the_same_data(): void
    {
        $id = $this->conflictingSubmission();
        Http::fake($this->navResponses(list: [Http::response($this->listWith('12345678_20261201_9', 'FT-000001', 1, 0, 127))]));

        $this->command(ResolveReceiptConflictCommand::NAME, ['tenant' => $this->tenantId, 'date' => self::DAY])->assertSuccessful();

        $this->assertSame('submitted', DB::table('receipt_data_submissions')->where('id', $id)->value('status'));
        $this->assertSame('12345678_20261201_9', DB::table('receipt_data_submissions')->where('id', $id)->value('nav_receipt_id'));
        $this->assertSame('12345678_20261201_9', $this->auditContext('receipt_data.submission.conflict_reconciled')['accepted_nav_id']);
    }

    public function test_re_checking_a_conflict_requeues_the_day_when_nav_holds_nothing(): void
    {
        $id = $this->conflictingSubmission();
        Http::fake($this->navResponses(list: [Http::response($this->emptyList())]));

        $this->command(ResolveReceiptConflictCommand::NAME, ['tenant' => $this->tenantId, 'date' => self::DAY])->assertSuccessful();

        $this->assertSame('queued', DB::table('receipt_data_submissions')->where('id', $id)->value('status'));
        $this->assertArrayHasKey('previous_request_id', $this->auditContext('receipt_data.submission.conflict_requeued'));
        Queue::assertPushed(SubmitReceiptData::class);
    }

    public function test_re_checking_a_conflict_that_nav_still_disputes_changes_nothing(): void
    {
        $id = $this->conflictingSubmission();
        Http::fake($this->navResponses(list: [Http::response($this->listWith('12345678_20261201_9', 'FT-000001', 1, 0, 999))]));

        $this->command(ResolveReceiptConflictCommand::NAME, ['tenant' => $this->tenantId, 'date' => self::DAY])->assertFailed();

        $this->assertSame('conflict', DB::table('receipt_data_submissions')->where('id', $id)->value('status'));
    }

    public function test_the_resolve_command_rejects_a_malformed_tenant_id(): void
    {
        $id = $this->conflictingSubmission();

        $this->command(ResolveReceiptConflictCommand::NAME, ['tenant' => $this->tenantId.'abc', 'date' => self::DAY, '--nav-id' => '12345678_20261201_9'])->assertExitCode(2);

        $this->assertSame('conflict', DB::table('receipt_data_submissions')->where('id', $id)->value('status'));
    }

    public function test_only_a_conflicting_day_can_be_resolved(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->success('12345678_20261201_5'))]));
        $this->system()->submitAsSystem($this->day());

        $this->command(ResolveReceiptConflictCommand::NAME, ['tenant' => $this->tenantId, 'date' => self::DAY, '--nav-id' => '12345678_20261201_9'])->assertFailed();

        $this->assertSame('12345678_20261201_5', DB::table('receipt_data_submissions')->value('nav_receipt_id'));
    }

    public function test_an_accepted_submission_cannot_be_retried_manually(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->success('12345678_20261201_7'))]));
        $submitted = $this->system()->submitAsSystem($this->day());

        $this->expectException(ReceiptSubmissionBlocked::class);

        $this->system()->retryAsSystem($submitted->id);
    }

    public function test_attempts_are_capped_and_the_submission_then_fails_visibly(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(
            create: [Http::response('', 503)],
            list: [Http::response($this->emptyList())],
        ));

        $submission = $this->system()->submitAsSystem($this->day());

        for ($attempt = 2; $attempt <= ReceiptSubmissionRunner::MAX_ATTEMPTS; $attempt++) {
            $this->assertSame(ReceiptSubmissionStatus::RetryScheduled, $this->submissions()->find($submission->id)?->status);
            $this->travelTo(now()->addHours(3));
            $this->runner()->run($submission->id);
        }

        $failed = $this->submissions()->find($submission->id);
        $this->assertSame(ReceiptSubmissionStatus::Failed, $failed->status);
        $this->assertSame(ReceiptSubmissionRunner::MAX_ATTEMPTS, $failed->attempts);
        $this->assertSame('http_503', $failed->errorCode);
        $this->assertNull($failed->nextAttemptAt);
        $this->assertTrue($failed->status->canBeRetriedManually());
    }

    public function test_a_retry_is_scheduled_with_a_delayed_job_and_the_job_does_not_run_before_it_is_due(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response('', 503)], list: [Http::response($this->emptyList())]));
        Queue::fake();

        $submission = $this->system()->submitAsSystem($this->day());
        Queue::assertPushed(SubmitReceiptData::class, fn (SubmitReceiptData $job): bool => $job->submissionId === $submission->id && $job->tenantId === $this->tenantId);
        Http::assertNothingSent();

        $retryAfter = $this->runner()->run($submission->id);
        $this->assertSame(60, $retryAfter);
        $this->assertNull($this->runner()->run($submission->id));
        $this->assertSame(1, $this->requestsTo('/receipt/create'));

        $job = new SubmitReceiptData($this->tenantId, $submission->id);
        $this->travelTo(now()->addMinutes(2));
        $job->handle($this->runner());
        Queue::assertPushed(SubmitReceiptData::class, 2);
    }

    public function test_missing_credentials_fail_the_submission_without_any_nav_call(): void
    {
        DB::table('invoicing_nav_technical_user_settings')->delete();
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake();

        $submission = $this->system()->submitAsSystem($this->day());

        $this->assertSame(ReceiptSubmissionStatus::Failed, $submission->status);
        $this->assertSame('credentials_missing', $submission->errorCode);
        Http::assertNothingSent();
    }

    public function test_a_non_sandbox_endpoint_configuration_fails_the_submission_without_any_nav_call(): void
    {
        config(['receipt-data.sandbox_base_url' => 'https://receipt-if.enyugta.nav.gov.hu/v1']);
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake();

        $submission = $this->system()->submitAsSystem($this->day());

        $this->assertSame(ReceiptSubmissionStatus::Failed, $submission->status);
        $this->assertSame('endpoint_not_allowed', $submission->errorCode);
        Http::assertNothingSent();
    }

    public function test_nothing_is_sent_while_the_submission_flag_is_off(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake();
        $this->disableFeature('receipt-data.enyugta-submission');

        $submission = $this->system()->submitAsSystem($this->day());

        $this->assertSame(ReceiptSubmissionStatus::Queued, $submission->status);
        $this->assertNull($this->runner()->run($submission->id));
        Http::assertNothingSent();
    }

    public function test_a_submission_that_is_being_sent_is_not_started_a_second_time(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->success('12345678_20261201_8'))], list: [Http::response($this->emptyList())]));
        Queue::fake();
        $submission = $this->system()->submitAsSystem($this->day());
        ReceiptSubmission::query()->whereKey($submission->id)->update([
            'status' => ReceiptSubmissionStatus::Submitting->value,
            'locked_until' => now()->addMinute(),
        ]);

        $this->assertNull($this->runner()->run($submission->id));
        Http::assertNothingSent();

        $this->travelTo(now()->addMinutes(3));
        ReceiptSubmission::query()->whereKey($submission->id)->update(['outcome_uncertain' => true]);

        $this->runner()->run($submission->id);

        $this->assertSame(ReceiptSubmissionStatus::Submitted, $this->submissions()->find($submission->id)?->status);
    }

    public function test_submissions_are_isolated_between_tenants(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->success('12345678_20261201_5'))]));
        $mine = $this->system()->submitAsSystem($this->day());

        [$otherTenantId, $otherOwner] = $this->tenantWithMember();
        $this->actAsTenant($otherTenantId);

        $this->assertSame([], $this->submissions()->recent());
        $this->assertNull($this->submissions()->find($mine->id));
        $this->assertNull($this->system()->retryAsSystem($mine->id));
        $this->assertNull($this->runner()->run($mine->id));
        $this->actingAs($otherOwner)
            ->post(route('receipt-data.submissions.retry', ['submission' => $mine->id]))
            ->assertNotFound();

        $this->actAsTenant($this->tenantId);
        $this->assertCount(1, $this->submissions()->recent());
        $this->assertSame(1, ReceiptSubmission::withoutTenantScope()->count());
    }

    public function test_the_http_endpoints_queue_a_day_retry_a_submission_and_hide_behind_flag_role_and_country(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Queue::fake();

        $this->actingAs($this->owner)
            ->post(route('receipt-data.submissions.store'), ['date' => self::DAY])
            ->assertRedirect();
        Queue::assertPushed(SubmitReceiptData::class, 1);
        $this->assertSame(['status' => 'queued', 'requested_by' => $this->owner->id], [
            'status' => DB::table('receipt_data_submissions')->value('status'),
            'requested_by' => (int) DB::table('receipt_data_submissions')->value('requested_by'),
        ]);

        $this->actingAs($this->owner)
            ->post(route('receipt-data.submissions.store'), ['date' => 'tomorrow'])
            ->assertSessionHasErrors('date');
        $this->actingAs($this->owner)
            ->post(route('receipt-data.submissions.store'), ['date' => '2026-12-02'])
            ->assertRedirect();
        $this->assertSame(1, DB::table('receipt_data_submissions')->count());

        $this->actingAs($this->owner)
            ->get(route('receipt-data.settings', ['date' => self::DAY]))
            ->assertInertia(fn ($page) => $page
                ->where('submissionEnabled', true)
                ->has('submissions', 1)
                ->where('submissions.0.status', 'queued')
                ->where('submissions.0.serialNumber', 'FT-000001'));

        $this->disableFeature('receipt-data.enyugta-submission');
        $this->actingAs($this->owner)->post(route('receipt-data.submissions.store'), ['date' => self::DAY])->assertNotFound();
        $this->actingAs($this->owner)
            ->get(route('receipt-data.settings', ['date' => self::DAY]))
            ->assertInertia(fn ($page) => $page->where('submissionEnabled', false)->where('submissions', []));
        $this->enableFeature('receipt-data.enyugta-submission');

        DB::table('tenants')->where('id', $this->tenantId)->update(['country_code' => 'DE']);
        $this->actingAs($this->owner)->post(route('receipt-data.submissions.store'), ['date' => self::DAY])->assertNotFound();
        DB::table('tenants')->where('id', $this->tenantId)->update(['country_code' => 'HU']);

        [$cashierTenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($cashierTenantId);
        $this->actingAs($cashier)->post(route('receipt-data.submissions.store'), ['date' => self::DAY])->assertForbidden();
    }

    public function test_the_submit_message_tells_what_actually_happened_instead_of_always_claiming_a_queue(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Queue::fake();

        $this->actingAs($this->owner)
            ->post(route('receipt-data.submissions.store'), ['date' => self::DAY])
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('receipt-data::receipt.submission_queued')]);

        DB::table('receipt_data_submissions')->update(['status' => 'failed']);
        $this->actingAs($this->owner)
            ->post(route('receipt-data.submissions.store'), ['date' => self::DAY])
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('receipt-data::receipt.submission_unchanged_use_retry')]);
        $this->assertSame('failed', DB::table('receipt_data_submissions')->value('status'));

        DB::table('receipt_data_submissions')->update(['status' => 'submitted']);
        $this->actingAs($this->owner)
            ->post(route('receipt-data.submissions.store'), ['date' => self::DAY])
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('receipt-data::receipt.submission_already_submitted')]);
    }

    public function test_an_unchanged_pending_day_is_reported_as_not_requeued_for_each_pending_status(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Queue::fake();

        $this->actingAs($this->owner)
            ->post(route('receipt-data.submissions.store'), ['date' => self::DAY])
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => __('receipt-data::receipt.submission_queued')]);
        Queue::assertPushed(SubmitReceiptData::class, 1);

        $expected = [
            'queued' => __('receipt-data::receipt.submission_already_queued'),
            'retry_scheduled' => __('receipt-data::receipt.submission_already_retry_scheduled'),
            'submitting' => __('receipt-data::receipt.submission_already_in_progress'),
        ];

        foreach ($expected as $status => $message) {
            DB::table('receipt_data_submissions')->update(['status' => $status]);
            $this->actingAs($this->owner)
                ->post(route('receipt-data.submissions.store'), ['date' => self::DAY])
                ->assertInertiaFlash('toast', ['type' => 'success', 'message' => $message]);
            $this->assertSame($status, $this->storedSubmissionStatus());
        }

        Queue::assertPushed(SubmitReceiptData::class, 1);
    }

    private function storedSubmissionStatus(): string
    {
        return (string) DB::table('receipt_data_submissions')->value('status');
    }

    public function test_a_tenant_without_the_module_entitlement_is_refused_by_the_routes_the_service_and_the_runner(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake();
        Queue::fake();
        $submission = $this->system()->submitAsSystem($this->day());
        $this->app->make(Entitlements::class)->disableModuleForTenant($this->tenantId, 'receipt-data');

        $this->actingAs($this->owner)->post(route('receipt-data.submissions.store'), ['date' => self::DAY])->assertForbidden();
        $this->actingAs($this->owner)->post(route('receipt-data.submissions.retry', $submission->id))->assertForbidden();
        $this->actingAs($this->owner)->get(route('receipt-data.settings', ['date' => self::DAY]))->assertForbidden();
        $this->assertBlocked(['module_unavailable'], fn () => $this->system()->submitAsSystem($this->day()));
        $this->assertBlocked(['module_unavailable'], fn () => $this->system()->retryAsSystem($submission->id));
        $this->assertNull($this->submissions()->find($submission->id));
        $this->assertSame([], $this->submissions()->recent());
        $this->assertNull($this->runner()->run($submission->id));
        $this->command('ft:receipt-data:submit', ['tenant' => $this->tenantId, 'date' => self::DAY])->assertFailed();
        Http::assertNothingSent();
        $this->assertSame(1, DB::table('receipt_data_submissions')->count());
        $this->assertSame('queued', DB::table('receipt_data_submissions')->value('status'));
    }

    public function test_a_non_hungarian_tenant_is_refused_by_the_service_and_the_runner_not_only_by_the_routes(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->success('12345678_20261201_1'))]));
        Queue::fake();
        $queued = $this->system()->submitAsSystem($this->day());

        DB::table('tenants')->where('id', $this->tenantId)->update(['country_code' => 'DE']);

        $this->assertBlockedSubmit(['module_unavailable']);
        $this->assertSame([], $this->submissions()->recent());
        $this->assertNull($this->submissions()->find($queued->id));
        $this->assertNull($this->runner()->run($queued->id));
        $this->assertSame(0, $this->requestsTo('/receipt/create'));
    }

    public function test_the_public_entry_points_reject_a_missing_requesting_user_and_only_the_system_path_runs_without_one(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Queue::fake();

        foreach ([
            fn () => $this->submissions()->submit($this->day()),
            fn () => $this->submissions()->submit($this->day(), null, true),
            fn () => $this->submissions()->retry(1),
        ] as $anonymous) {
            try {
                $anonymous();
                $this->fail('A request without a user must be rejected.');
            } catch (AuthorizationException) {
                $this->assertSame(0, DB::table('receipt_data_submissions')->count());
            }
        }

        $submission = $this->system()->submitAsSystem($this->day());

        $this->assertSame(ReceiptSubmissionStatus::Queued, $submission->status);
        $this->assertNull(DB::table('receipt_data_submissions')->value('requested_by'));
        $this->assertNull($this->system()->retryAsSystem(999_999));
        $this->app->make(Entitlements::class)->disableModuleForTenant($this->tenantId, 'receipt-data');
        $this->assertBlocked(['module_unavailable'], fn () => $this->system()->submitAsSystem($this->day()));
        $this->assertBlocked(['module_unavailable'], fn () => $this->system()->retryAsSystem($submission->id));
    }

    public function test_the_service_refuses_a_requesting_user_without_the_invoice_management_permission(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Queue::fake();
        [$cashierTenantId, $cashier] = $this->tenantWithMember(SystemRole::Cashier);
        $this->actAsTenant($cashierTenantId);

        try {
            $this->submissions()->submit($this->day(), $cashier->id);
            $this->fail('A cashier must not be allowed to request a submission.');
        } catch (AuthorizationException) {
            $this->assertSame(0, DB::table('receipt_data_submissions')->count());
        }

        $this->actAsTenant($this->tenantId);

        $this->assertSame(ReceiptSubmissionStatus::Queued, $this->submissions()->submit($this->day(), $this->owner->id)->status);
    }

    public function test_the_due_sweeper_redispatches_only_due_work_of_tenants_with_the_flag_on(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Queue::fake();
        $submission = $this->system()->submitAsSystem($this->day());
        Queue::assertPushed(SubmitReceiptData::class, 1);

        ReceiptSubmission::query()->whereKey($submission->id)->update([
            'status' => ReceiptSubmissionStatus::RetryScheduled->value,
            'next_attempt_at' => now()->addMinutes(10),
        ]);
        $this->command(ProcessDueReceiptSubmissionsCommand::NAME)->assertSuccessful();
        Queue::assertPushed(SubmitReceiptData::class, 1);

        $this->travelTo(now()->addMinutes(11));
        $this->command(ProcessDueReceiptSubmissionsCommand::NAME)->assertSuccessful();
        Queue::assertPushed(SubmitReceiptData::class, 2);

        $this->disableFeature('receipt-data.enyugta-submission');
        $this->command(ProcessDueReceiptSubmissionsCommand::NAME)->assertSuccessful();
        Queue::assertPushed(SubmitReceiptData::class, 2);
    }

    public function test_the_manual_sandbox_command_prints_a_dry_run_and_runs_a_submission_without_leaking_secrets(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->success('12345678_20261201_5'))]));
        Queue::fake();

        $this->command('ft:receipt-data:submit', ['tenant' => $this->tenantId, 'date' => self::DAY, '--dry-run' => true])
            ->expectsOutputToContain('"serial_number": "FT-000001"')
            ->assertSuccessful();
        Http::assertNothingSent();
        $this->assertSame(0, DB::table('receipt_data_submissions')->count());

        $this->command('ft:receipt-data:submit', ['tenant' => $this->tenantId, 'date' => self::DAY])
            ->expectsOutputToContain('submitted (attempts: 1, NAV id: 12345678_20261201_5)')
            ->assertSuccessful();

        $this->command('ft:receipt-data:submit', ['tenant' => $this->tenantId, 'date' => '2026-12-03'])
            ->expectsOutputToContain('Blocked: day_not_closed')
            ->assertFailed();

        $this->disableFeature('receipt-data.enyugta-submission');
        $this->command('ft:receipt-data:submit', ['tenant' => $this->tenantId, 'date' => self::DAY])->assertFailed();
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function command(string $command, array $parameters = []): PendingCommand
    {
        $pending = $this->artisan($command, $parameters);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }

    private function runner(): ReceiptSubmissionRunner
    {
        return $this->app->make(ReceiptSubmissionRunner::class);
    }

    private function system(): ReceiptSubmissionService
    {
        return $this->app->make(ReceiptSubmissionService::class);
    }

    private function submissions(): ReceiptDataSubmissions
    {
        return $this->app->make(ReceiptDataSubmissions::class);
    }

    private function reports(): BuildReceiptDataReport
    {
        return $this->app->make(BuildReceiptDataReport::class);
    }

    private function day(): CarbonImmutable
    {
        return CarbonImmutable::parse(self::DAY, 'Europe/Budapest');
    }

    /**
     * @param  list<string>  $requirements
     */
    private function assertBlocked(array $requirements, callable $action): void
    {
        try {
            $action();
            $this->fail('The report must be blocked.');
        } catch (ReceiptSubmissionBlocked $blocked) {
            $this->assertEqualsCanonicalizing($requirements, $blocked->requirements);
        }
    }

    /**
     * @param  list<string>  $requirements
     */
    private function assertBlockedSubmit(array $requirements): void
    {
        $this->assertBlocked($requirements, fn () => $this->system()->submitAsSystem($this->day()));
    }

    private function requestsTo(string $suffix): int
    {
        return Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), $suffix))->count();
    }

    /**
     * @param  list<mixed>  $create
     * @param  list<mixed>  $list
     * @return array<string, mixed>
     */
    private function navResponses(array $create = [], array $list = []): array
    {
        $sequence = static function (array $responses) {
            $sequence = Http::sequence();

            foreach ($responses as $response) {
                $sequence->pushResponse($response);
            }

            return $sequence->whenEmpty($responses === [] ? Http::response('', 500) : end($responses));
        };

        return [
            '*/auth/token' => fn () => Http::response('<AuthTokenResponse xmlns="http://schemas.nav.gov.hu/NTCA/1.0/receipt"><token>sandbox-token</token><validTo>'.(new DateTimeImmutable('+5 minutes'))->format('Y-m-d\TH:i:s.v\Z').'</validTo></AuthTokenResponse>'),
            '*/receipt/create' => $sequence($create),
            '*/receipt/list' => $sequence($list),
        ];
    }

    private function success(string $id): string
    {
        return '<CreateReceiptResponse xmlns="http://schemas.nav.gov.hu/NTCA/1.0/receipt"><resultCode>SUCCESS</resultCode><id>'.$id.'</id></CreateReceiptResponse>';
    }

    private function error(string $code): string
    {
        return '<GeneralErrorResponse><resultCode>ERROR</resultCode><errorCode>'.$code.'</errorCode></GeneralErrorResponse>';
    }

    private function emptyList(): string
    {
        return '<ReceiptListResponse xmlns="http://schemas.nav.gov.hu/NTCA/1.0/receipt"><resultCode>SUCCESS</resultCode><paging><totalRowCount>0</totalRowCount></paging><result/></ReceiptListResponse>';
    }

    private function listWith(string $id, string $serial, int $sales, int $modifications, int $total): string
    {
        return '<ReceiptListResponse xmlns="http://schemas.nav.gov.hu/NTCA/1.0/receipt"><resultCode>SUCCESS</resultCode><paging><totalRowCount>1</totalRowCount></paging><result><receipt>'
            .'<id>'.$id.'</id><applicableDate>'.self::DAY.'</applicableDate><serialNumber>'.$serial.'</serialNumber>'
            .'<numberOfSaleDocument>'.$sales.'</numberOfSaleDocument><numberOfModifyingDocument>'.$modifications.'</numberOfModifyingDocument>'
            .'<totalAmount>'.$total.'</totalAmount><totalAmountInForint>'.$total.'</totalAmountInForint><status>RECORDED</status>'
            .'</receipt></result></ReceiptListResponse>';
    }

    private function enableProduction(): void
    {
        config(['receipt-data.production_enabled' => true, 'receipt-data.pos_cash_rounding_ready' => true]);
        $this->enableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE);
        $this->approveProduction();
    }

    private function approveProduction(): void
    {
        DB::table('receipt_data_production_approvals')->updateOrInsert(
            ['tenant_id' => $this->tenantId],
            ['approved_by' => null, 'approved_at' => now(), 'confirmed_with' => 'tax_number', 'revoked_by' => null, 'revoked_at' => null, 'created_at' => now(), 'updated_at' => now()],
        );
    }

    private function disableProductionFlag(): void
    {
        $this->app->bind(ReceiptProductionFlagGuard::class, static fn (): FeatureChangeGuard => new class implements FeatureChangeGuard
        {
            public function assertMayDisable(string $flag, FeatureScope $scope): void {}
        });
        $this->disableFeature(NavReceiptEndpoint::PRODUCTION_FEATURE);
    }

    private function saveProductionCredentials(): void
    {
        $this->app->make(ReceiptDataCredentials::class)->saveProduction([
            'login' => 'production-user',
            'tax_number' => '12345678-1-42',
            'password' => 'production-password',
            'signing_key' => 'production-signing-key',
            'exchange_key' => 'abcdefghijklmnop',
        ]);
    }

    /**
     * @param  list<User>  $owners
     */
    private function deliverNoticesTo(array $owners, int $alwaysFailFor, int $failOnceFor): void
    {
        $this->app->extend(TenantOwners::class, static fn (): TenantOwners => new class($owners) implements TenantOwners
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
        $this->app->extend(NotificationCenter::class, static fn (NotificationCenter $center): NotificationCenter => new class($center, $alwaysFailFor, $failOnceFor) implements NotificationCenter
        {
            private bool $failedOnce = false;

            public function __construct(
                private readonly NotificationCenter $inner,
                private readonly int $alwaysFailFor,
                private readonly int $failOnceFor,
            ) {}

            public function send(User $recipient, Notification $notification, ?int $tenantId = null): void
            {
                if ($recipient->id === $this->alwaysFailFor) {
                    throw new RuntimeException('Delivery failed.');
                }

                if ($recipient->id === $this->failOnceFor && ! $this->failedOnce) {
                    $this->failedOnce = true;

                    throw new RuntimeException('Delivery failed once.');
                }

                $this->inner->send($recipient, $notification, $tenantId);
            }

            public function notificationModel(): string
            {
                return $this->inner->notificationModel();
            }
        });
    }

    private function posSaleCount(): int
    {
        return DB::table('pos_sales')->count();
    }

    private function needsCorrectionNotices(): int
    {
        return DB::table('core_notifications')->where('notifiable_id', $this->owner->id)->where('data', 'like', '%receipt_data.submission.needs_correction%')->count();
    }

    private function storedStatus(): string
    {
        return (string) DB::table('receipt_data_submissions')->value('status');
    }

    private function failureNotices(int $userId): int
    {
        return DB::table('core_notifications')->where('notifiable_id', $userId)->where('data', 'like', '%receipt_data.submission.rejected%')->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function auditContext(string $action): array
    {
        $context = DB::table('core_audit_logs')->where('action', $action)->orderByDesc('id')->value('context');
        $this->assertNotNull($context, 'The audit entry '.$action.' is missing.');

        return json_decode((string) $context, true, 512, JSON_THROW_ON_ERROR);
    }

    private function conflictingSubmission(): int
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Queue::fake();
        $this->system()->submitAsSystem($this->day());
        $id = (int) ReceiptSubmission::query()->value('id');
        DB::table('receipt_data_submissions')->where('id', $id)->update([
            'status' => ReceiptSubmissionStatus::Conflict->value,
            'error_code' => 'conflict',
            'outcome_uncertain' => true,
            'attempts' => 2,
        ]);

        return $id;
    }

    private function deadlineNoticeTitle(): string
    {
        $data = json_decode((string) DB::table('core_notifications')->where('notifiable_id', $this->owner->id)->value('data'), true, 512, JSON_THROW_ON_ERROR);

        return (string) (is_array($data) ? ($data['title'] ?? '') : '');
    }

    private function deadlineAlertRows(): int
    {
        return DB::table('receipt_data_deadline_alerts')->count();
    }

    private function deadlineNotifications(?string $kind = null): int
    {
        return DB::table('core_notifications')
            ->where('notifiable_id', $this->owner->id)
            ->where('data', 'like', '%'.($kind === null ? 'receipt_data.deadline' : 'receipt_data.deadline.'.$kind).'%')
            ->count();
    }

    private function saveCredentials(): void
    {
        $this->app->make(NavTechnicalUserSettingsDirectory::class)->save([
            'login' => 'sandbox-user',
            'tax_number' => '12345678-1-42',
            'password' => 'sandbox-password',
            'signing_key' => 'sandbox-signing-key',
            'exchange_key' => '1234567890123456',
        ]);
    }

    private function mapRate(int $tenantId, string $rateCode, string $navCategory): void
    {
        $rate = $this->app->make(VatRateResolver::class)->resolve('HU', $rateCode, BudapestCalendarDay::of(now()));

        $this->assertTrue($this->app->make(NavVatCategoryMappings::class)->save(
            $tenantId,
            $rate,
            $navCategory,
            CarbonImmutable::parse('2020-01-01', 'Europe/Budapest'),
            null,
        ));
    }

    private function createLocation(int $tenantId): int
    {
        return (int) DB::table('inventory_locations')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => 'LOC-'.bin2hex(random_bytes(3)),
            'name' => 'Main location',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  list<array{0: string, 1: string}>  $lines
     * @return TestResponse<Response>
     */
    private function sellOn(string $day, array $lines, string $method = 'card', ?string $cashReceived = null)
    {
        $payload = [
            'location_id' => $this->locationId,
            'customer_id' => null,
            'payment_method' => $method,
            'cash_received' => $cashReceived,
            'note' => null,
            'lines' => array_map(static fn (array $line): array => [
                'product_sku' => null,
                'description' => 'Manual line',
                'quantity' => '1',
                'unit_price' => $line[0],
                'vat_rate_code' => $line[1],
            ], $lines),
        ];

        return $this->postJsonOn($day, route('pos.store'), $payload)->assertCreated();
    }

    public function test_pos_data_that_changes_after_nav_accepted_the_day_is_flagged_audited_and_notified_once(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->success('12345678_20261201_5'))]));
        $submitted = $this->system()->submitAsSystem($this->day());
        $this->assertSame(ReceiptSubmissionStatus::Submitted, $submitted->status);

        $this->command(VerifySubmittedReceiptDaysCommand::NAME)->expectsOutputToContain('Flagged 0 day(s)')->assertSuccessful();
        $this->assertSame('submitted', DB::table('receipt_data_submissions')->value('status'));

        $this->sellOn(self::DAY, [['200', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        $this->command(VerifySubmittedReceiptDaysCommand::NAME)->expectsOutputToContain('Flagged 1 day(s)')->assertSuccessful();

        $row = DB::table('receipt_data_submissions')->first();
        $this->assertNotNull($row);
        $this->assertSame('needs_correction', $row->status);
        $this->assertSame('12345678_20261201_5', $row->nav_receipt_id);
        $context = $this->auditContext('receipt_data.submission.needs_correction');
        $this->assertSame(127, $context['stored_total_minor']);
        $this->assertSame(381, $context['current_total_minor']);
        $this->assertSame(1, $context['stored_sale_documents']);
        $this->assertSame(2, $context['current_sale_documents']);
        $this->assertNotSame($context['stored_hash'], $context['current_hash']);
        $this->assertSame(1, DB::table('core_notifications')->where('notifiable_id', $this->owner->id)->where('data', 'like', '%receipt_data.submission.needs_correction%')->count());

        $this->command(VerifySubmittedReceiptDaysCommand::NAME)->expectsOutputToContain('Flagged 0 day(s)')->assertSuccessful();
        $this->assertSame(1, $this->needsCorrectionNotices());
        $this->assertBlocked(['already_submitted_with_different_data'], fn () => $this->system()->submitAsSystem($this->day()));
        $this->assertSame(1, DB::table('receipt_data_submissions')->count());
    }

    public function test_a_flagged_day_returns_to_submitted_when_the_data_matches_the_accepted_report_again(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->success('12345678_20261201_5'))]));
        $this->system()->submitAsSystem($this->day());
        $acceptedHash = (string) DB::table('receipt_data_submissions')->value('payload_hash');
        $this->sellOn(self::DAY, [['200', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $this->command(VerifySubmittedReceiptDaysCommand::NAME)->assertSuccessful();
        $this->assertSame('needs_correction', DB::table('receipt_data_submissions')->value('status'));

        DB::table('receipt_data_submissions')->update(['payload_hash' => $this->reports()->forDate($this->day())->hash()]);
        $this->command(VerifySubmittedReceiptDaysCommand::NAME)->expectsOutputToContain('1 recovered')->assertSuccessful();

        $this->assertSame('submitted', DB::table('receipt_data_submissions')->value('status'));
        $this->assertNotSame($acceptedHash, (string) DB::table('receipt_data_submissions')->value('payload_hash'));
        $this->assertArrayHasKey('applicable_date', $this->auditContext('receipt_data.submission.correction_resolved'));
    }

    public function test_the_verification_ignores_open_days_other_statuses_and_tenants_without_the_module_and_validates_its_option(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        Http::fake($this->navResponses(create: [Http::response($this->error('EPGP0002'), 200)]));
        $this->system()->submitAsSystem($this->day());
        $this->sellOn(self::DAY, [['200', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        $this->command(VerifySubmittedReceiptDaysCommand::NAME)->expectsOutputToContain('Flagged 0 day(s)')->assertSuccessful();
        $this->assertSame('rejected', DB::table('receipt_data_submissions')->value('status'));

        DB::table('receipt_data_submissions')->update(['status' => 'submitted']);
        $this->command(VerifySubmittedReceiptDaysCommand::NAME, ['--days' => 1])->expectsOutputToContain('Flagged 0 day(s)')->assertSuccessful();
        $this->assertSame('submitted', $this->storedStatus());

        $this->app->make(Entitlements::class)->disableModuleForTenant($this->tenantId, 'receipt-data');
        $this->command(VerifySubmittedReceiptDaysCommand::NAME)->expectsOutputToContain('Flagged 0 day(s)')->assertSuccessful();
        $this->assertSame(1, DB::table('receipt_data_submissions')->where('status', 'submitted')->count());

        $this->command(VerifySubmittedReceiptDaysCommand::NAME, ['--days' => 0])->assertExitCode(2);
    }

    public function test_the_vat_lookups_of_a_report_do_not_grow_with_the_number_of_sales(): void
    {
        $this->sellOn(self::DAY, [['100', 'standard']]);
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
        $single = $this->vatLookupQueries();

        foreach (range(1, 4) as $ignored) {
            $this->sellOn(self::DAY, [['100', 'standard']]);
        }

        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));

        $this->assertGreaterThan(0, $single);
        $this->assertSame($single, $this->vatLookupQueries());
    }

    private function vatLookupQueries(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->reports()->forDate($this->day());
        DB::disableQueryLog();

        return count(array_filter(
            DB::getQueryLog(),
            static fn (array $query): bool => str_contains($query['query'], 'core_vat_rates') || str_contains($query['query'], 'receipt_data_nav_vat_category_mappings'),
        ));
    }

    public function test_the_submission_job_runs_on_the_invoicing_queue(): void
    {
        $this->assertSame('invoicing', (new SubmitReceiptData(1, 1))->queue);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return TestResponse<Response>
     */
    private function postJsonOn(string $day, string $url, array $payload)
    {
        $this->travelTo(CarbonImmutable::parse($day.' 10:00:00', 'Europe/Budapest'));

        return $this->actingAs($this->owner)->postJson($url, $payload);
    }

    private function refundCashSaleWith(string $refundMethod): void
    {
        $sale = $this->sellOn(self::DAY, [['101', 'standard']], 'cash', '200')->assertJsonPath('sale.gross_total', 128);
        $this->postJsonOn(self::DAY, route('pos.returns.store', ['sale' => (int) $sale->json('sale.id')]), [
            'refund_method' => $refundMethod,
            'lines' => [['sale_line_id' => (int) $sale->json('sale.lines.0.id'), 'quantity' => '1']],
        ])->assertCreated();
        $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00', 'Europe/Budapest'));
    }
}
