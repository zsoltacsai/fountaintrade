<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Incoming;

use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use FountainTrade\InvoicingHu\Console\PruneIncomingInvoicesCommand;
use FountainTrade\InvoicingHu\Console\SyncIncomingInvoicesCommand;
use FountainTrade\InvoicingHu\Incoming\IncomingInvoiceSync;
use FountainTrade\InvoicingHu\Jobs\SyncIncomingInvoices;
use FountainTrade\InvoicingHu\Lifecycle\IncomingInvoicePurger;
use FountainTrade\InvoicingHu\Models\IncomingInvoice;
use FountainTrade\InvoicingHu\Tests\Concerns\PreparesIncomingInvoices;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class IncomingInvoiceLifecycleTest extends TestCase
{
    use PreparesIncomingInvoices;
    use RefreshDatabase;

    public function test_the_purger_is_tagged_and_removes_every_row_and_file_of_the_tenant_only(): void
    {
        [$first, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'AAA-1', 'issueDate' => '2026-12-01']);
        $this->incomingSync($first);
        $firstPath = (string) DB::table('invoicinghu_incoming_invoices')->where('tenant_id', $first)->value('raw_path');
        [$second] = $this->incomingTenant(fake: $fake);
        Storage::fake('s3');
        $this->incomingSync($second);
        $secondPath = (string) DB::table('invoicinghu_incoming_invoices')->where('tenant_id', $second)->value('raw_path');
        Storage::disk('s3')->put($firstPath, 'x');

        $tagged = collect($this->app->tagged(TenantDataPurger::TAG))->filter(static fn (TenantDataPurger $purger): bool => $purger instanceof IncomingInvoicePurger);
        $this->assertCount(1, $tagged);
        $this->assertSame('invoicing-hu', $tagged->first()->module());

        $removed = $this->app->make(IncomingInvoicePurger::class)->purge($first);

        $this->assertGreaterThanOrEqual(4, $removed);

        foreach (['invoicinghu_incoming_invoices', 'invoicinghu_incoming_invoice_lines', 'invoicinghu_incoming_vat_summary', 'invoicinghu_incoming_sync_runs'] as $table) {
            $this->assertSame(0, DB::table($table)->where('tenant_id', $first)->count(), $table);
            $this->assertGreaterThan(0, DB::table($table)->where('tenant_id', $second)->count(), $table);
        }

        Storage::disk('s3')->assertMissing($firstPath);
        Storage::disk('s3')->assertExists($secondPath);
    }

    public function test_the_prune_command_deletes_invoices_past_the_retention_with_their_files(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'OLD-1', 'issueDate' => '2026-12-01']);
        $fake->addInbound(['number' => 'NEW-1', 'issueDate' => '2026-12-02']);
        $this->incomingSync($tenantId);
        $old = IncomingInvoice::query()->where('invoice_number', 'OLD-1')->sole();
        $old->forceFill(['issue_date' => '2018-12-17'])->save();
        $oldPath = (string) $old->raw_path;
        $newPath = (string) IncomingInvoice::query()->where('invoice_number', 'NEW-1')->value('raw_path');

        $this->assertSame(0, Artisan::call(PruneIncomingInvoicesCommand::NAME, ['--dry-run' => true]));
        $this->assertSame(2, DB::table('invoicinghu_incoming_invoices')->count());

        $this->assertSame(0, Artisan::call(PruneIncomingInvoicesCommand::NAME));

        $this->assertSame(['NEW-1'], DB::table('invoicinghu_incoming_invoices')->pluck('invoice_number')->all());
        $this->assertSame(1, DB::table('invoicinghu_incoming_invoice_lines')->count());
        $this->assertSame(1, DB::table('invoicinghu_incoming_vat_summary')->count());
        Storage::disk('s3')->assertMissing($oldPath);
        Storage::disk('s3')->assertExists($newPath);
    }

    public function test_the_prune_command_deletes_each_tenants_expired_rows_and_leaves_the_other_tenants_rows_alone(): void
    {
        [$first, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'A-OLD', 'issueDate' => '2026-12-01']);
        $fake->addInbound(['number' => 'A-NEW', 'issueDate' => '2026-12-02']);
        $this->incomingSync($first);
        [$second] = $this->incomingTenant(fake: $fake);
        $this->incomingSync($second);
        $this->assertSame(4, DB::table('invoicinghu_incoming_invoices')->count());

        IncomingInvoice::query()->withoutGlobalScopes()->where('tenant_id', $first)->where('invoice_number', 'A-OLD')->update(['issue_date' => '2018-01-01']);
        IncomingInvoice::query()->withoutGlobalScopes()->where('tenant_id', $second)->where('invoice_number', 'A-NEW')->update(['issue_date' => '2018-01-02']);
        $keptIds = DB::table('invoicinghu_incoming_invoices')->where('issue_date', '>', '2020-01-01')->pluck('id')->all();
        $this->assertCount(2, $keptIds);
        $linesBefore = DB::table('invoicinghu_incoming_invoice_lines')->whereIn('incoming_invoice_id', $keptIds)->count();
        $summariesBefore = DB::table('invoicinghu_incoming_vat_summary')->whereIn('incoming_invoice_id', $keptIds)->count();
        $this->assertGreaterThan(0, $linesBefore);

        $this->assertSame(0, Artisan::call(PruneIncomingInvoicesCommand::NAME));

        $this->assertSame(2, DB::table('invoicinghu_incoming_invoices')->count());
        $this->assertEqualsCanonicalizing($keptIds, DB::table('invoicinghu_incoming_invoices')->pluck('id')->all());
        $this->assertSame($linesBefore, DB::table('invoicinghu_incoming_invoice_lines')->count());
        $this->assertSame($summariesBefore, DB::table('invoicinghu_incoming_vat_summary')->count());
        $this->assertSame(1, DB::table('invoicinghu_incoming_invoices')->where('tenant_id', $first)->count());
        $this->assertSame(1, DB::table('invoicinghu_incoming_invoices')->where('tenant_id', $second)->count());
        $this->assertGreaterThan(0, DB::table('invoicinghu_incoming_invoice_lines')->where('tenant_id', $first)->count());
        $this->assertGreaterThan(0, DB::table('invoicinghu_incoming_invoice_lines')->where('tenant_id', $second)->count());
    }

    public function test_the_retention_window_is_configurable_and_zero_disables_it(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'AAA-1', 'issueDate' => '2026-12-01']);
        $this->incomingSync($tenantId);
        IncomingInvoice::query()->update(['issue_date' => '2024-12-17']);

        $this->assertSame(0, Artisan::call(PruneIncomingInvoicesCommand::NAME, ['--years' => 0]));
        $this->assertSame(1, DB::table('invoicinghu_incoming_invoices')->count());

        $this->assertSame(0, Artisan::call(PruneIncomingInvoicesCommand::NAME, ['--years' => 3]));
        $this->assertSame(1, DB::table('invoicinghu_incoming_invoices')->count());

        $this->assertSame(0, Artisan::call(PruneIncomingInvoicesCommand::NAME, ['--years' => 1]));
        $this->assertSame(0, DB::table('invoicinghu_incoming_invoices')->count());
    }

    public function test_the_retention_rule_is_declared_with_its_enforcing_command(): void
    {
        $rule = collect((array) config('core_retention.rules'))->firstWhere('id', 'invoicing-hu.incoming_invoices');

        $this->assertIsArray($rule);
        $this->assertSame(PruneIncomingInvoicesCommand::NAME, $rule['enforced_by']);
        $this->assertArrayHasKey($rule['enforced_by'], Artisan::all());
        $this->assertSame(8, config('invoicing-hu.incoming.retention_years'));
    }

    public function test_the_command_queues_only_the_enabled_tenants(): void
    {
        Queue::fake();
        [$enabled] = $this->incomingTenant();
        [$withoutFlag] = $this->incomingTenant(flag: false);
        [$withoutPackage] = $this->incomingTenant(entitled: false);

        $this->assertSame(0, Artisan::call(SyncIncomingInvoicesCommand::NAME));

        Queue::assertPushed(SyncIncomingInvoices::class, 1);
        Queue::assertPushed(SyncIncomingInvoices::class, static fn (SyncIncomingInvoices $job): bool => $job->tenantId === $enabled && $job->initiatedBy === 'schedule');
        Queue::assertNotPushed(SyncIncomingInvoices::class, static fn (SyncIncomingInvoices $job): bool => in_array($job->tenantId, [$withoutFlag, $withoutPackage], true));
    }

    public function test_the_command_runs_one_tenant_inline_for_a_period_and_reports_the_result(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'AAA-1', 'issueDate' => '2026-11-10']);

        $this->assertSame(0, Artisan::call(SyncIncomingInvoicesCommand::NAME, ['--tenant' => (string) $tenantId, '--from' => '2026-11-01', '--to' => '2026-11-30']));

        $this->assertStringContainsString('new invoices: 1', Artisan::output());
        $this->assertSame(1, DB::table('invoicinghu_incoming_invoices')->where('tenant_id', $tenantId)->count());
        $this->assertSame('command', DB::table('invoicinghu_incoming_sync_runs')->value('initiated_by'));
    }

    public function test_the_command_refuses_bad_options_and_a_tenant_that_is_not_enabled(): void
    {
        [$withoutFlag] = $this->incomingTenant(flag: false);

        $this->assertSame(2, Artisan::call(SyncIncomingInvoicesCommand::NAME, ['--from' => '2026-11-01']));
        $this->assertSame(2, Artisan::call(SyncIncomingInvoicesCommand::NAME, ['--tenant' => (string) $withoutFlag, '--from' => 'yesterday']));
        $this->assertSame(1, Artisan::call(SyncIncomingInvoicesCommand::NAME, ['--tenant' => (string) $withoutFlag]));
        $this->assertStringContainsString('feature_disabled', Artisan::output());
    }

    public function test_the_synchronisation_and_the_pruning_are_scheduled_daily(): void
    {
        $events = collect($this->app->make(Schedule::class)->events());
        $sync = $events->first(static fn ($event): bool => str_contains((string) $event->command, SyncIncomingInvoicesCommand::NAME));
        $prune = $events->first(static fn ($event): bool => str_contains((string) $event->command, PruneIncomingInvoicesCommand::NAME));

        $this->assertNotNull($sync);
        $this->assertNotNull($prune);
        $this->assertSame('30 3 * * *', $sync->expression);
        $this->assertSame('30 4 * * *', $prune->expression);
    }

    public function test_the_job_is_tenant_aware_unique_per_tenant_and_runs_on_the_invoicing_queue(): void
    {
        $job = new SyncIncomingInvoices(7, 'schedule');

        $this->assertSame(7, $job->tenantId());
        $this->assertSame('7', $job->uniqueId());
        $this->assertSame('invoicing', $job->queue);
    }

    public function test_the_job_runs_a_synchronisation_and_swallows_a_refusal(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'AAA-1', 'issueDate' => '2026-12-01']);
        $this->switchTenant($tenantId);

        (new SyncIncomingInvoices($tenantId, 'schedule'))->handle($this->app->make(IncomingInvoiceSync::class));
        $this->assertSame(1, IncomingInvoice::query()->count());

        [$withoutKeys] = $this->incomingTenant(credentials: false);
        $this->switchTenant($withoutKeys);
        (new SyncIncomingInvoices($withoutKeys, 'schedule'))->handle($this->app->make(IncomingInvoiceSync::class));
        $this->assertSame(0, DB::table('invoicinghu_incoming_invoices')->where('tenant_id', $withoutKeys)->count());
    }

    public function test_the_down_migration_is_empty_and_keeps_the_invoices(): void
    {
        [$tenantId, , $fake] = $this->incomingTenant();
        $fake->addInbound(['number' => 'AAA-1', 'issueDate' => '2026-12-01']);
        $this->incomingSync($tenantId);
        $migration = require dirname(__DIR__, 2).'/database/migrations/2027_01_06_100000_create_invoicinghu_incoming_invoices_tables.php';

        $migration->down();

        $this->assertTrue(Schema::hasTable('invoicinghu_incoming_invoices'));
        $this->assertSame(1, DB::table('invoicinghu_incoming_invoices')->count());
    }
}
