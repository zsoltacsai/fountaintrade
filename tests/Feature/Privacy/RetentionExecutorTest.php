<?php

declare(strict_types=1);

namespace Tests\Feature\Privacy;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordRetention;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimes;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequests;
use FountainTrade\Core\Contracts\Privacy\TenantFinalization;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycle;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Privacy\PrivacyDeadlineReminders;
use FountainTrade\Core\Tests\Concerns\InteractsWithTenantRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class RetentionExecutorTest extends TestCase
{
    use InteractsWithTenantRoles;
    use RefreshDatabase;

    private const array UNTRACKED_TABLES = ['core_audit_logs', 'core_consent_logs'];

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('exports');
        config(['core_privacy.export_disk' => 'exports']);
        $this->tenant = Tenant::create(['name' => 'Retention Store', 'country_code' => 'HU']);
        $this->other = Tenant::create(['name' => 'Bystander Store', 'country_code' => 'HU']);
        $this->actAsTenant($this->tenant);
    }

    public function test_an_open_request_is_reminded_once_before_and_once_after_its_deadline(): void
    {
        $this->memberWithRole($this->tenant, SystemRole::Owner);
        $soon = $this->request($this->tenant, now()->addDays(3));
        $later = $this->request($this->tenant, now()->addDays(20));

        $reminders = app(PrivacyDeadlineReminders::class);

        $this->assertSame(['due_soon' => 1, 'overdue' => 0], $reminders->send());
        $this->assertSame(['due_soon' => 0, 'overdue' => 0], $reminders->send());
        $this->assertNotNull(DB::table('core_privacy_requests')->where('id', $soon)->value('reminded_at'));
        $this->assertNull(DB::table('core_privacy_requests')->where('id', $later)->value('reminded_at'));
        $this->assertSame(1, DB::table('core_notifications')->where('tenant_id', $this->tenant->id)->count());

        $this->assertSame(['due_soon' => 0, 'overdue' => 1], $reminders->send(CarbonImmutable::now()->addDays(5)));
        $this->assertSame(['due_soon' => 0, 'overdue' => 0], $reminders->send(CarbonImmutable::now()->addDays(6)));
        $this->assertSame(2, DB::table('core_notifications')->where('tenant_id', $this->tenant->id)->count());
    }

    public function test_the_reminder_carries_no_personal_data_and_skips_closed_requests_and_deleted_workspaces(): void
    {
        $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->request($this->tenant, now()->addDays(2), subject: 'zita@example.test');
        $closed = $this->request($this->tenant, now()->addDays(2));
        DB::table('core_privacy_requests')->where('id', $closed)->update(['status' => 'completed']);
        $this->request($this->other, now()->addDays(2));
        $this->other->delete();

        $this->assertSame(['due_soon' => 1, 'overdue' => 0], app(PrivacyDeadlineReminders::class)->send(dryRun: true));
        $this->assertSame(0, DB::table('core_notifications')->count());

        $this->assertSame(0, Artisan::call('ft:privacy:remind-deadlines'));

        $notification = (string) DB::table('core_notifications')->value('data');
        $this->assertSame(1, DB::table('core_notifications')->count());
        $this->assertStringNotContainsString('zita@example.test', $notification);
    }

    public function test_extending_a_request_rearms_its_reminders(): void
    {
        $this->memberWithRole($this->tenant, SystemRole::Owner);
        $id = $this->request($this->tenant, now()->addDays(3));
        $reminders = app(PrivacyDeadlineReminders::class);
        $reminders->send();

        app(PrivacyRequests::class)->extend($id, $this->tenant->id, null);

        $row = DB::table('core_privacy_requests')->where('id', $id)->first();
        $this->assertNull($row->reminded_at);
        $this->assertNull($row->overdue_notified_at);
        $this->assertNotNull($row->extended_until);
    }

    public function test_the_cutoff_follows_the_accounting_period_of_the_regime_and_only_applies_to_accounting_rules(): void
    {
        $retention = app(ExpiredRecordRetention::class);
        $now = CarbonImmutable::parse('2030-06-01');
        $years = app(PrivacyRegimes::class)->forCountry('HU')->accountingRetentionYears;

        $this->assertSame(
            $now->subYears($years)->startOfYear()->toDateString(),
            $retention->cutoffFor('invoicing.invoices', 'HU', $now)?->toDateString(),
        );
        $this->assertNull($retention->cutoffFor('core.audit_logs', 'HU', $now));
        $this->assertNull($retention->cutoffFor('no.such_rule', 'HU', $now));
    }

    public function test_expired_accounting_records_lose_their_personal_data_while_the_rest_is_untouched(): void
    {
        $oldInvoice = $this->invoice($this->tenant, '2010-05-01');
        $recentInvoice = $this->invoice($this->tenant, '2030-03-01');
        $otherOldInvoice = $this->invoice($this->other, '2010-05-01');
        $oldSale = $this->sale($this->tenant, '2010-05-01');
        $recentSale = $this->sale($this->tenant, '2030-03-01');
        $oldReceipt = $this->receipt($this->tenant, '2010-05-01');
        $recentReceipt = $this->receipt($this->tenant, '2030-03-01');
        $now = CarbonImmutable::parse('2030-06-01');
        $retention = app(ExpiredRecordRetention::class);

        $dryRun = $retention->anonymizeExpired($now, dryRun: true);
        $this->assertNotEmpty($dryRun);
        $this->assertNull($dryRun[0]['outcome']);
        $this->assertSame('Zita Zöld', DB::table('invoicing_invoices')->where('id', $oldInvoice)->value('buyer_name'));

        $results = $retention->anonymizeExpired($now);

        $anonymized = [];
        foreach ($results as $result) {
            $anonymized[$result['tenant_id'].':'.$result['rule']] = $result['outcome']?->anonymized;
        }
        $this->assertSame(1, $anonymized[$this->tenant->id.':invoicing.invoices']);
        $this->assertSame(1, $anonymized[$this->tenant->id.':pos.sales']);
        $this->assertSame(1, $anonymized[$this->tenant->id.':purchasing.receipts']);

        $invoice = DB::table('invoicing_invoices')->where('id', $oldInvoice)->first();
        $this->assertSame('[anonymized]', $invoice->buyer_name);
        $this->assertNull($invoice->buyer_tax_number);
        $this->assertNull($invoice->buyer_city);
        $this->assertNull($invoice->note);
        $this->assertSame('HU', $invoice->buyer_country_code);
        $this->assertSame(1270, (int) $invoice->gross_total);
        $this->assertSame('Zita Zöld', DB::table('invoicing_invoices')->where('id', $recentInvoice)->value('buyer_name'));
        $this->assertSame('[anonymized]', DB::table('invoicing_invoices')->where('id', $otherOldInvoice)->value('buyer_name'));

        $sale = DB::table('pos_sales')->where('id', $oldSale)->first();
        $this->assertNull($sale->customer_id);
        $this->assertNull($sale->note);
        $this->assertSame(1270, (int) $sale->gross_total);
        $this->assertSame('Sale note', DB::table('pos_sales')->where('id', $recentSale)->value('note'));

        $receipt = DB::table('purchasing_receipts')->where('id', $oldReceipt)->first();
        $this->assertNull($receipt->supplier_name);
        $this->assertNull($receipt->note);
        $this->assertSame(1270, (int) $receipt->gross_total);
        $this->assertSame('Gizi Supplier', DB::table('purchasing_receipts')->where('id', $recentReceipt)->value('supplier_name'));

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'privacy.retention.anonymized')->where('tenant_id', $this->tenant->id)->where('subject_id', 'invoicing.invoices')->count());

        $second = $retention->anonymizeExpired($now);
        foreach ($second as $result) {
            $this->assertSame(0, $result['outcome']?->anonymized);
        }
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'privacy.retention.anonymized')->where('tenant_id', $this->tenant->id)->where('subject_id', 'invoicing.invoices')->count());
    }

    public function test_the_anonymize_command_runs_without_expired_records(): void
    {
        $this->invoice($this->tenant, now()->toDateString());

        $this->assertSame(0, Artisan::call('ft:retention:anonymize-expired', ['--dry-run' => true]));
        $this->assertSame(0, Artisan::call('ft:retention:anonymize-expired'));
        $this->assertSame('Zita Zöld', DB::table('invoicing_invoices')->where('tenant_id', $this->tenant->id)->value('buyer_name'));
    }

    public function test_an_erased_workspace_is_removed_only_after_the_accounting_period_and_nothing_of_it_remains(): void
    {
        $owner = $this->memberWithRole($this->tenant, SystemRole::Owner);
        $this->memberWithRole($this->other, SystemRole::Owner);
        $this->enableFeature('core.tenant-lifecycle');
        $this->invoice($this->tenant, now()->toDateString());
        $this->sale($this->tenant, now()->toDateString());
        $this->receipt($this->tenant, now()->toDateString());
        $this->subscription($this->tenant);
        $otherInvoice = $this->invoice($this->other, now()->toDateString());
        $this->subscription($this->other);
        Storage::disk('exports')->put('tenant-exports/'.$this->tenant->id.'/old.json', '{}');
        Storage::disk('exports')->put('tenant-exports/'.$this->other->id.'/keep.json', '{}');

        $this->actingAs($owner)->postJson(route('core.tenant-lifecycle.deletion.request'), ['password' => 'password'])->assertStatus(202);
        $this->assertSame([$this->tenant->id], app(TenantLifecycle::class)->purgeDue(CarbonImmutable::now()->addDays(31)));

        $finalization = app(TenantFinalization::class);
        $this->assertSame([], $finalization->finalizeDue(CarbonImmutable::now()->addYears(3)));
        $this->assertSame([], $finalization->finalizeDue(CarbonImmutable::now()->addYears(8)));
        $this->assertNotNull(Tenant::withTrashed()->find($this->tenant->id));

        $when = CarbonImmutable::now()->addYears(10);
        $this->assertSame([$this->tenant->id], $finalization->finalizeDue($when, dryRun: true));
        $this->assertNotNull(Tenant::withTrashed()->find($this->tenant->id));

        $this->assertSame([$this->tenant->id], $finalization->finalizeDue($when));

        $this->assertNull(Tenant::withTrashed()->find($this->tenant->id));
        foreach ($this->tablesWithTenantId() as $table) {
            $this->assertSame(0, DB::table($table)->where('tenant_id', $this->tenant->id)->count(), $table);
        }
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'tenant.finalized')->where('subject_id', (string) $this->tenant->id)->count());
        $this->assertEmpty(Storage::disk('exports')->allFiles('tenant-exports/'.$this->tenant->id));

        $this->assertNotNull(Tenant::query()->find($this->other->id));
        $this->assertSame(1, DB::table('invoicing_invoices')->where('id', $otherInvoice)->count());
        $this->assertSame(1, DB::table('billing_subscriptions')->where('tenant_id', $this->other->id)->count());
        $this->assertSame(['tenant-exports/'.$this->other->id.'/keep.json'], Storage::disk('exports')->allFiles('tenant-exports/'.$this->other->id));

        $this->assertSame([], $finalization->finalizeDue($when));
    }

    public function test_a_workspace_that_was_not_erased_is_never_finalized(): void
    {
        $this->invoice($this->tenant, now()->toDateString());
        $this->tenant->delete();

        $this->assertSame([], app(TenantFinalization::class)->finalizeDue(CarbonImmutable::now()->addYears(20)));
        $this->assertNotNull(Tenant::withTrashed()->find($this->tenant->id));
        $this->assertSame(0, Artisan::call('ft:tenants:finalize', ['--dry-run' => true]));
        $this->assertSame(0, Artisan::call('ft:tenants:finalize'));
    }

    /**
     * @return list<string>
     */
    private function tablesWithTenantId(): array
    {
        $tables = DB::table('information_schema.columns')
            ->where('table_schema', DB::connection()->getDatabaseName())
            ->where('column_name', 'tenant_id')
            ->selectRaw('table_name as name')
            ->pluck('name')
            ->map(static fn (mixed $name): string => (string) $name)
            ->reject(static fn (string $name): bool => in_array($name, self::UNTRACKED_TABLES, true))
            ->unique()
            ->values()
            ->all();

        $this->assertNotEmpty($tables);

        return $tables;
    }

    private function request(Tenant $tenant, DateTimeInterface $dueAt, string $subject = '1'): int
    {
        return (int) DB::table('core_privacy_requests')->insertGetId([
            'tenant_id' => $tenant->id,
            'type' => 'access',
            'status' => 'open',
            'subject_type' => 'customer',
            'subject_id' => $subject,
            'regime' => 'eu',
            'channel' => 'workspace',
            'received_at' => now(),
            'due_at' => $dueAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function invoice(Tenant $tenant, string $date): int
    {
        return (int) DB::table('invoicing_invoices')->insertGetId([
            'tenant_id' => $tenant->id,
            'status' => 'issued',
            'buyer_name' => 'Zita Zöld',
            'buyer_tax_number' => '12345678-1-42',
            'buyer_country_code' => 'HU',
            'buyer_postal_code' => '1051',
            'buyer_city' => 'Budapest',
            'buyer_address_line' => 'Fő utca 1.',
            'currency_code' => 'HUF',
            'net_total' => 1000,
            'vat_total' => 270,
            'gross_total' => 1270,
            'note' => 'Invoice note',
            'actor_id' => 1,
            'invoice_date' => $date,
            'created_at' => $date,
            'updated_at' => $date,
        ]);
    }

    private function sale(Tenant $tenant, string $date): int
    {
        return (int) DB::table('pos_sales')->insertGetId([
            'tenant_id' => $tenant->id,
            'location_id' => 1,
            'customer_id' => 1,
            'currency_code' => 'HUF',
            'payment_method' => 'card',
            'net_total' => 1000,
            'vat_total' => 270,
            'gross_total' => 1270,
            'paid_total' => 1270,
            'change_total' => 0,
            'note' => 'Sale note',
            'actor_id' => 1,
            'receipt_token' => bin2hex(random_bytes(32)),
            'completed_at' => $date,
            'created_at' => $date,
            'updated_at' => $date,
        ]);
    }

    private function receipt(Tenant $tenant, string $date): int
    {
        return (int) DB::table('purchasing_receipts')->insertGetId([
            'tenant_id' => $tenant->id,
            'supplier_id' => null,
            'supplier_name' => 'Gizi Supplier',
            'location_id' => 1,
            'currency_code' => 'HUF',
            'net_total' => 1000,
            'vat_total' => 270,
            'gross_total' => 1270,
            'note' => 'Receipt note',
            'actor_id' => 1,
            'received_at' => $date,
            'created_at' => $date,
            'updated_at' => $date,
        ]);
    }

    private function subscription(Tenant $tenant): void
    {
        $id = DB::table('billing_subscriptions')->where('tenant_id', $tenant->id)->value('id')
            ?? DB::table('billing_subscriptions')->insertGetId([
                'tenant_id' => $tenant->id,
                'public_id' => strtoupper(bin2hex(random_bytes(13))),
                'status' => 'active',
                'billing_mode' => 'comped',
                'plan_slug' => 'business',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        DB::table('billing_subscription_events')->insert([
            'subscription_id' => $id,
            'tenant_id' => $tenant->id,
            'event' => 'created',
            'to_status' => 'active',
            'billing_mode' => 'comped',
            'plan_slug' => 'business',
            'source' => 'test',
            'occurred_at' => now(),
        ]);
        DB::table('billing_notice_logs')->insert(['subscription_id' => $id, 'notice_key' => 'test', 'sent_at' => now()]);
    }
}
