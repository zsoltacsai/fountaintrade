<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Incoming;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Invoicing\Contracts\NavSoftwareIdentifier;
use FountainTrade\InvoicingHu\Incoming\IncomingInvoiceGate;
use FountainTrade\InvoicingHu\Incoming\IncomingInvoiceSync;
use FountainTrade\InvoicingHu\Incoming\IncomingPayloadStore;
use FountainTrade\InvoicingHu\Incoming\IncomingSyncRefused;
use FountainTrade\InvoicingHu\Models\IncomingInvoice;
use FountainTrade\InvoicingHu\Models\IncomingInvoiceLine;
use FountainTrade\InvoicingHu\Models\IncomingSyncRun;
use FountainTrade\InvoicingHu\Models\IncomingVatSummary;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesIncomingInvoices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class IncomingInvoiceSyncTest extends TestCase
{
    use PreparesIncomingInvoices;
    use RefreshDatabase;

    public function test_the_first_run_fetches_the_last_90_days_in_windows_of_at_most_35_days(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'SZ-1', 'issueDate' => '2026-09-25']);
        $fake->addInbound(['number' => 'SZ-2', 'issueDate' => '2026-11-10']);
        $fake->addInbound(['number' => 'SZ-3', 'issueDate' => '2026-12-17']);
        $fake->addInbound(['number' => 'SZ-OLD', 'issueDate' => '2026-08-01']);

        $result = $this->incomingSync($tenantId);

        $this->assertSame(3, $result->windows);
        $this->assertSame(3, $result->stored);
        $this->assertTrue($result->complete());
        $digests = $this->requestedOperations($fake, 'queryInvoiceDigest');
        $this->assertCount(3, $digests);
        $this->assertSame(['2026-09-19', '2026-10-24', '2026-11-28'], array_map(fn (string $body): string => $this->between($body, 'dateFrom'), $digests));
        $this->assertSame(['2026-10-23', '2026-11-27', '2026-12-18'], array_map(fn (string $body): string => $this->between($body, 'dateTo'), $digests));
        $this->assertSame(['SZ-1', 'SZ-2', 'SZ-3'], IncomingInvoice::query()->orderBy('issue_date')->pluck('invoice_number')->all());
        $this->assertSame(3, IncomingSyncRun::query()->where('status', IncomingSyncRun::OK)->count());
        $this->assertSame(['INBOUND'], array_values(array_unique(array_map(fn (string $body): string => $this->between($body, 'invoiceDirection'), $digests))));
    }

    public function test_the_invoice_lines_the_vat_summary_and_the_raw_xml_are_stored(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'SZ-1', 'issueDate' => '2026-12-01', 'lines' => [
            ['description' => 'Konzultáció', 'net' => '1000.00', 'rate' => '0.2700'],
            ['description' => 'Utazás', 'net' => '240.00', 'rate' => '0.0500'],
        ]]);

        $this->incomingSync($tenantId);

        $invoice = IncomingInvoice::query()->sole();
        $this->assertSame('11111111', $invoice->supplier_tax_number);
        $this->assertSame('Beszállító Kft.', $invoice->supplier_name);
        $this->assertSame('HUF', $invoice->currency_code);
        $this->assertSame('normal', $invoice->invoice_category);
        $this->assertSame(1240, $invoice->net_minor);
        $this->assertSame(282, $invoice->vat_minor);
        $this->assertSame(1522, $invoice->gross_minor);
        $this->assertSame(1240, $invoice->net_huf_minor);
        $this->assertSame('1051 Budapest, Fő utca 12', $invoice->supplier_address);
        $this->assertNotNull($invoice->details_fetched_at);
        $this->assertSame(2, IncomingInvoiceLine::query()->count());
        $this->assertSame(2, IncomingVatSummary::query()->count());
        $this->assertSame([2700, 500], IncomingVatSummary::query()->orderBy('position')->pluck('vat_rate_bp')->all());
        $this->assertStringStartsWith('tenants/'.$tenantId.'/invoicing-hu/incoming/', (string) $invoice->raw_path);
        $stored = Storage::disk('s3')->get((string) $invoice->raw_path);
        $this->assertIsString($stored);
        $xml = $this->app->make(IncomingPayloadStore::class)->read((string) $invoice->raw_path);
        $this->assertIsString($xml);
        $this->assertStringContainsString('<invoiceNumber>SZ-1</invoiceNumber>', $xml);
        $this->assertSame(hash('sha256', $xml), $invoice->raw_sha256);
        $this->assertStringNotContainsString('SZ-1', $stored);
        $this->assertStringNotContainsString('invoiceNumber', $stored);
        $this->assertStringStartsNotWith("\x1f\x8b", $stored);
        $this->assertSame($xml, gzdecode(Crypt::decryptString($stored)));
    }

    public function test_every_page_of_a_window_is_read_and_compressed_invoice_data_is_decoded(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->digestPageSize = 2;
        $fake->compressInvoiceData = true;

        foreach (range(1, 5) as $index) {
            $fake->addInbound(['number' => 'SZ-'.$index, 'issueDate' => '2026-12-0'.$index]);
        }

        $result = $this->incomingSync($tenantId, '2026-12-01', '2026-12-18');

        $this->assertSame(1, $result->windows);
        $this->assertSame(5, IncomingInvoice::query()->count());
        $this->assertSame(5, IncomingInvoice::query()->whereNotNull('details_fetched_at')->count());
        $this->assertCount(3, $this->requestedOperations($fake, 'queryInvoiceDigest'));
        $this->assertSame(3, IncomingSyncRun::query()->sole()->pages);
        $this->assertSame(5, IncomingSyncRun::query()->sole()->digests);
        $this->assertSame(['1', '2', '3'], array_map(fn (string $body): string => $this->between($body, 'page'), $this->requestedOperations($fake, 'queryInvoiceDigest')));
    }

    public function test_a_second_run_is_idempotent_and_asks_for_details_only_of_new_or_changed_invoices(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'SZ-1', 'issueDate' => '2026-12-16']);
        $fake->addInbound(['number' => 'SZ-2', 'issueDate' => '2026-12-17']);
        $this->incomingSync($tenantId);
        $this->assertCount(2, $this->requestedOperations($fake, 'queryInvoiceData'));

        $second = $this->incomingSync($tenantId);

        $this->assertSame(0, $second->stored);
        $this->assertSame(0, $second->updated);
        $this->assertCount(2, $this->requestedOperations($fake, 'queryInvoiceData'));
        $this->assertSame(2, IncomingInvoice::query()->count());
        $this->assertSame(2, IncomingInvoiceLine::query()->count());

        $fake->addInbound(['number' => 'SZ-3', 'issueDate' => '2026-12-18']);
        $fake->reviseInbound('SZ-2', 'TRXCHANGED', '2026-12-12T08:00:00.000Z');
        $third = $this->incomingSync($tenantId);

        $this->assertSame(1, $third->stored);
        $this->assertSame(1, $third->updated);
        $this->assertCount(4, $this->requestedOperations($fake, 'queryInvoiceData'));
        $this->assertSame(3, IncomingInvoice::query()->count());
        $this->assertSame(3, IncomingInvoiceLine::query()->count());
        $this->assertSame('TRXCHANGED', IncomingInvoice::query()->where('invoice_number', 'SZ-2')->value('nav_transaction_id'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function hungarianCalendarDays(): array
    {
        return [
            'winter, after midnight in Budapest' => ['2026-12-18 23:30:00', '2026-12-19'],
            'winter, before midnight in Budapest' => ['2026-12-18 22:30:00', '2026-12-18'],
            'summer, one minute before midnight in Budapest' => ['2026-06-30 21:59:00', '2026-06-30'],
            'summer, at midnight in Budapest' => ['2026-06-30 22:00:00', '2026-07-01'],
            'autumn clock change day, just after local midnight' => ['2026-10-24 22:30:00', '2026-10-25'],
            'autumn clock change day, late evening' => ['2026-10-25 22:30:00', '2026-10-25'],
            'spring clock change day, just after local midnight' => ['2026-03-28 23:30:00', '2026-03-29'],
            'spring clock change day, late evening' => ['2026-03-29 21:30:00', '2026-03-29'],
        ];
    }

    #[DataProvider('hungarianCalendarDays')]
    public function test_the_run_ends_on_the_hungarian_calendar_day_whatever_the_server_clock_says(string $now, string $expectedDay): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $this->travelTo($now);

        $this->incomingSync($tenantId);

        $digests = $this->requestedOperations($fake, 'queryInvoiceDigest');
        $this->assertSame($expectedDay, $this->between($digests[count($digests) - 1], 'dateTo'));
        $this->assertSame(CarbonImmutable::parse($expectedDay)->subDays(90)->toDateString(), $this->between($digests[0], 'dateFrom'));
    }

    public function test_the_next_run_starts_two_days_before_the_end_of_the_last_successful_window(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $this->incomingSync($tenantId);
        $this->travelTo('2026-12-19 10:00:00');
        $fake->requests = [];

        $this->incomingSync($tenantId);

        $this->assertSame('2026-12-16', $this->between($this->requestedOperations($fake, 'queryInvoiceDigest')[0], 'dateFrom'));
        $this->assertSame('2026-12-19', $this->between($this->requestedOperations($fake, 'queryInvoiceDigest')[0], 'dateTo'));
    }

    public function test_a_rejected_window_does_not_lose_the_other_windows_and_is_picked_up_by_the_next_run(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'SZ-1', 'issueDate' => '2026-09-25']);
        $fake->addInbound(['number' => 'SZ-2', 'issueDate' => '2026-11-10']);
        $fake->addInbound(['number' => 'SZ-3', 'issueDate' => '2026-12-17']);
        $fake->failingDigestPages = [1 => ['INVALID_REQUEST', 400]];

        $first = $this->incomingSync($tenantId);

        $this->assertSame(3, $first->windows);
        $this->assertSame(1, $first->failedWindows);
        $this->assertFalse($first->complete());
        $this->assertSame(['SZ-2', 'SZ-3'], IncomingInvoice::query()->orderBy('issue_date')->pluck('invoice_number')->all());
        $failed = IncomingSyncRun::query()->where('status', IncomingSyncRun::FAILED)->sole();
        $this->assertSame('2026-09-19', $failed->window_from->toDateString());
        $this->assertSame('INVALID_REQUEST', $failed->error_code);

        $second = $this->incomingSync($tenantId);

        $this->assertTrue($second->complete());
        $this->assertSame(['SZ-1', 'SZ-2', 'SZ-3'], IncomingInvoice::query()->orderBy('issue_date')->pluck('invoice_number')->all());
        $this->assertSame(0, IncomingSyncRun::query()->where('status', IncomingSyncRun::FAILED)->count());
        $this->assertSame(1, IncomingSyncRun::query()->where('status', IncomingSyncRun::SUPERSEDED)->count());
    }

    public function test_an_unavailable_nav_stops_the_run_and_the_next_run_resumes_at_the_failed_window(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'SZ-1', 'issueDate' => '2026-09-25']);
        $fake->addInbound(['number' => 'SZ-2', 'issueDate' => '2026-11-10']);
        $fake->addInbound(['number' => 'SZ-3', 'issueDate' => '2026-12-17']);
        $fake->beforeResponse = function () use ($fake): void {
            if (count($this->requestedOperations($fake, 'queryInvoiceDigest')) === 2) {
                $fake->beforeResponse = null;
                $fake->failingDigestPages = [1 => ['SERVICE_UNAVAILABLE', 503]];
            }
        };

        $first = $this->incomingSync($tenantId);

        $this->assertSame('SERVICE_UNAVAILABLE', $first->stoppedBecause);
        $this->assertSame(2, $first->windows);
        $this->assertSame(['SZ-1'], IncomingInvoice::query()->pluck('invoice_number')->all());
        $this->assertSame(2, IncomingSyncRun::query()->count());

        $second = $this->incomingSync($tenantId);

        $this->assertTrue($second->complete());
        $this->assertSame(['SZ-1', 'SZ-2', 'SZ-3'], IncomingInvoice::query()->orderBy('issue_date')->pluck('invoice_number')->all());
        $this->assertSame('2026-10-24', IncomingSyncRun::query()->where('status', IncomingSyncRun::SUPERSEDED)->sole()->window_from->toDateString());
    }

    public function test_an_invoice_whose_details_fail_is_counted_and_fetched_again_next_time(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'SZ-1', 'issueDate' => '2026-12-01']);
        $fake->addInbound(['number' => 'SZ-2', 'issueDate' => '2026-12-02']);
        $fake->failingInvoiceData = ['SZ-1'];

        $first = $this->incomingSync($tenantId);

        $this->assertSame(1, $first->failedInvoices);
        $this->assertFalse($first->complete());
        $this->assertNull(IncomingInvoice::query()->where('invoice_number', 'SZ-1')->value('details_fetched_at'));
        $this->assertNotNull(IncomingInvoice::query()->where('invoice_number', 'SZ-2')->value('details_fetched_at'));
        $this->assertSame(1, IncomingInvoiceLine::query()->count());

        $fake->failingInvoiceData = [];
        $second = $this->incomingSync($tenantId);

        $this->assertTrue($second->complete());
        $this->assertSame(2, IncomingInvoiceLine::query()->count());
    }

    public function test_an_unreadable_document_is_marked_and_not_fetched_again_until_it_changes(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'SZ-1', 'issueDate' => '2026-12-01', 'xml' => '<InvoiceData><nothing/></InvoiceData>']);

        $first = $this->incomingSync($tenantId);

        $this->assertSame(1, $first->failedInvoices);
        $this->assertSame('invoice_number_missing', IncomingInvoice::query()->sole()->unreadable_reason);
        $this->assertSame(0, IncomingInvoiceLine::query()->count());

        $this->incomingSync($tenantId);

        $this->assertCount(1, $this->requestedOperations($fake, 'queryInvoiceData'));
    }

    public function test_a_missing_query_right_stops_the_run_with_an_understandable_message(): void
    {
        [$tenantId, $owner, $fake] = $this->incomingTenant();
        $fake->missingQueryRight = true;
        $fake->addInbound(['number' => 'SZ-1', 'issueDate' => '2026-12-01']);

        $result = $this->incomingSync($tenantId);

        $this->assertSame('INVALID_USER_RELATION', $result->stoppedBecause);
        $this->assertSame(1, $result->windows);
        $this->assertSame(0, IncomingInvoice::query()->count());
        $status = $this->actingAs($owner)->getJson(route('invoicing.hu.incoming.status'))->assertOk();
        $status->assertJsonPath('runs.0.error_code', 'INVALID_USER_RELATION');
        $this->assertStringContainsString('query incoming invoices', (string) $status->json('runs.0.error_message'));
    }

    public function test_an_expired_or_invalid_token_fails_every_window_without_storing_anything(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'SZ-1', 'issueDate' => '2026-12-01']);
        $fake->forcedError = 'INVALID_EXCHANGE_TOKEN';
        $fake->forcedStatus = 400;

        $result = $this->incomingSync($tenantId);

        $this->assertSame(3, $result->failedWindows);
        $this->assertSame(0, IncomingInvoice::query()->count());
        $this->assertSame(3, IncomingSyncRun::query()->where('error_code', 'INVALID_EXCHANGE_TOKEN')->count());
    }

    public function test_an_open_breaker_stops_the_run_without_a_nav_call(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->forcedError = 'MAINTENANCE_MODE';
        $fake->forcedStatus = 503;

        $first = $this->incomingSync($tenantId);

        $this->assertSame('MAINTENANCE_MODE', $first->stoppedBecause);
        $fake->forcedError = null;
        $requests = count($fake->requests);

        $second = $this->incomingSync($tenantId);

        $this->assertSame('NAV_OUTAGE', $second->stoppedBecause);
        $this->assertCount($requests, $fake->requests);
    }

    public function test_missing_keys_are_refused_without_any_nav_call(): void
    {
        [$tenantId] = $this->incomingTenant(credentials: false);
        $this->switchTenant($tenantId);

        $this->assertRefused(IncomingSyncRefused::CREDENTIALS_MISSING, fn () => $this->app->make(IncomingInvoiceSync::class)->sync($tenantId, IncomingInvoiceSync::BY_COMMAND));
        Http::assertNothingSent();
        $this->assertSame(0, IncomingSyncRun::query()->count());
    }

    public function test_an_unusable_environment_is_refused_without_any_nav_call(): void
    {
        [$tenantId] = $this->incomingTenant();
        $this->switchTenant($tenantId);
        config(['invoicing.nav.software.id' => 'too-short']);

        $this->assertRefused(IncomingSyncRefused::ENVIRONMENT_UNAVAILABLE, fn () => $this->app->make(IncomingInvoiceSync::class)->sync($tenantId, IncomingInvoiceSync::BY_COMMAND));

        config(['invoicing.nav.software.id' => NavSoftwareIdentifier::PLACEHOLDER, 'invoicing-hu.nav.production_enabled' => true]);
        $this->enableFeature('invoicing-hu.nav-production', FeatureScope::tenant($tenantId));
        DB::table('invoicinghu_nav_production_approvals')->insert(['tenant_id' => $tenantId, 'approved_at' => now(), 'confirmed_with' => 'tax_number', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertRefused(IncomingSyncRefused::ENVIRONMENT_UNAVAILABLE, fn () => $this->app->make(IncomingInvoiceSync::class)->sync($tenantId, IncomingInvoiceSync::BY_COMMAND));
        Http::assertNothingSent();
        $this->assertSame(0, IncomingSyncRun::query()->count());
    }

    public function test_a_seeded_business_plan_passes_the_package_gate_and_a_starter_plan_without_the_module_does_not(): void
    {
        [$business] = $this->incomingTenant();
        $this->switchTenant($business);
        $this->assertNull($this->app->make(IncomingInvoiceGate::class)->blocker($business));

        [$starter] = $this->incomingTenant(entitled: false);
        $this->switchTenant($starter);
        $this->app->make(Entitlements::class)->assignPlanForTenant($starter, 'starter');
        $this->assertSame(IncomingSyncRefused::PACKAGE_NOT_ENTITLED, $this->app->make(IncomingInvoiceGate::class)->blocker($starter));
    }

    public function test_the_feature_the_package_and_the_permission_are_checked_before_anything_is_sent(): void
    {
        [$withoutFlag] = $this->incomingTenant(flag: false);
        $this->switchTenant($withoutFlag);
        $this->assertRefused(IncomingSyncRefused::FEATURE_DISABLED, fn () => $this->app->make(IncomingInvoiceSync::class)->sync($withoutFlag, IncomingInvoiceSync::BY_COMMAND));

        [$withoutPackage] = $this->incomingTenant(entitled: false);
        $this->switchTenant($withoutPackage);
        $this->assertRefused(IncomingSyncRefused::PACKAGE_NOT_ENTITLED, fn () => $this->app->make(IncomingInvoiceSync::class)->sync($withoutPackage, IncomingInvoiceSync::BY_COMMAND));

        [$cashierTenant, $cashier] = $this->incomingTenant(role: SystemRole::Cashier);
        $this->switchTenant($cashierTenant);
        $this->assertRefused(IncomingSyncRefused::NOT_AUTHORIZED, fn () => $this->app->make(IncomingInvoiceSync::class)->sync($cashierTenant, IncomingInvoiceSync::BY_USER, null, null, $cashier));

        Http::assertNothingSent();
    }

    public function test_a_run_that_is_already_in_progress_is_not_started_twice(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $this->switchTenant($tenantId);
        $lock = Cache::lock('invoicing-hu:incoming-sync:'.$tenantId, 60);
        $this->assertTrue($lock->get());

        $this->assertRefused(IncomingSyncRefused::SYNC_IN_PROGRESS, fn () => $this->app->make(IncomingInvoiceSync::class)->sync($tenantId, IncomingInvoiceSync::BY_COMMAND));
        $this->assertCount(0, $fake->requests);
        $lock->release();
    }

    public function test_the_tenants_data_stays_apart(): void
    {
        [$first, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'SZ-1', 'issueDate' => '2026-12-01']);
        $this->incomingSync($first);
        [$second] = $this->incomingTenant(fake: $fake);
        $this->incomingSync($second);

        $this->assertSame(2, DB::table('invoicinghu_incoming_invoices')->count());
        $this->assertSame([$first, $second], DB::table('invoicinghu_incoming_invoices')->orderBy('id')->pluck('tenant_id')->map(static fn (mixed $id): int => (int) $id)->all());
        $this->switchTenant($first);
        $this->assertSame(1, IncomingInvoice::query()->count());
        $this->assertSame(1, IncomingInvoiceLine::query()->count());
        $this->assertSame(1, IncomingVatSummary::query()->count());
        $this->assertSame(3, IncomingSyncRun::query()->count());
        $this->assertSame(0, IncomingInvoice::query()->where('tenant_id', $second)->count());
        $paths = DB::table('invoicinghu_incoming_invoices')->orderBy('tenant_id')->pluck('raw_path')->all();
        $this->assertStringStartsWith('tenants/'.$first.'/', (string) $paths[0]);
        $this->assertStringStartsWith('tenants/'.$second.'/', (string) $paths[1]);
        $this->assertNotSame($paths[0], $paths[1]);
    }

    public function test_no_invoice_data_or_secret_reaches_the_logs_or_the_audit_trail(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'SZ-SECRET-77', 'issueDate' => '2026-12-01', 'supplierName' => 'Titkos Beszállító Zrt.']);
        $fake->addInbound(['number' => 'SZ-BAD', 'issueDate' => '2026-12-02', 'xml' => '<InvoiceData/>']);
        $fake->failingDigestPages = [1 => ['INVALID_REQUEST', 400]];
        $logged = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $event) use (&$logged): void {
            $logged[] = [$event->message, $event->context];
        });

        $this->incomingSync($tenantId);
        $this->incomingSync($tenantId);

        $audited = json_encode(DB::table('core_audit_logs')->where('action', 'invoicing-hu.incoming.synced')->get());
        $this->assertNotSame('[]', $audited);

        foreach ([json_encode($logged), $audited, json_encode(DB::table('invoicinghu_incoming_sync_runs')->get())] as $output) {
            foreach (['SZ-SECRET-77', 'SZ-BAD', 'Titkos Beszállító', $this->navAccount['password'], $this->navAccount['signing_key'], $this->navAccount['exchange_key']] as $needle) {
                $this->assertStringNotContainsString($needle, (string) $output);
            }
        }
    }

    public function test_the_audit_trail_records_the_run_without_invoice_data(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'SZ-1', 'issueDate' => '2026-12-01']);

        $this->incomingSync($tenantId);

        $entries = $this->app->make(AuditLog::class)->recent($tenantId, 10);
        $entry = collect($entries)->first(static fn ($candidate): bool => $candidate->action === 'invoicing-hu.incoming.synced');
        $this->assertNotNull($entry);
        $this->assertSame(1, $entry->context['stored']);
        $this->assertSame('command', $entry->context['initiated_by']);
    }

    private function between(string $xml, string $element): string
    {
        return preg_match('~<(?:\w+:)?'.$element.'>([^<]*)</~', $xml, $match) === 1 ? $match[1] : '';
    }

    private function assertRefused(string $reason, callable $action): void
    {
        try {
            $action();
            $this->fail('The synchronisation must be refused.');
        } catch (IncomingSyncRefused $refused) {
            $this->assertSame($reason, $refused->reason);
        }
    }
}
