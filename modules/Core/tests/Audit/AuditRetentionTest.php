<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Audit;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AuditRetentionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create(['name' => 'Alpha Store']);
    }

    public function test_the_prune_command_deletes_entries_older_than_the_retention_window(): void
    {
        $this->record('test.old', CarbonImmutable::now()->subDays(100));
        $this->record('test.recent', CarbonImmutable::now()->subDay());

        $this->assertSame(0, Artisan::call('ft:audit:prune', ['--days' => 30]));

        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'test.old')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'test.recent')->count());
    }

    public function test_the_dry_run_only_reports_the_entries(): void
    {
        $this->record('test.old', CarbonImmutable::now()->subDays(100));

        $this->assertSame(0, Artisan::call('ft:audit:prune', ['--days' => 30, '--dry-run' => true]));
        $this->assertStringContainsString('Would delete 1 audit log entries', Artisan::output());

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'test.old')->count());
    }

    public function test_the_configured_retention_window_is_used_by_default(): void
    {
        config(['core_audit.retention_days' => 10]);
        $this->record('test.old', CarbonImmutable::now()->subDays(20));
        $this->record('test.recent', CarbonImmutable::now()->subDay());

        $this->assertSame(0, Artisan::call('ft:audit:prune'));

        $this->assertSame(0, DB::table('core_audit_logs')->where('action', 'test.old')->count());
        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'test.recent')->count());
    }

    public function test_a_zero_retention_window_disables_the_command(): void
    {
        $this->record('test.old', CarbonImmutable::now()->subDays(400));

        $this->assertSame(0, Artisan::call('ft:audit:prune', ['--days' => 0]));
        $this->assertStringContainsString('Audit log retention is disabled.', Artisan::output());

        $this->assertSame(1, DB::table('core_audit_logs')->where('action', 'test.old')->count());
    }

    private function record(string $action, CarbonImmutable $occurredAt): void
    {
        $this->app->make(AuditLog::class)->record(new AuditEntry(
            action: $action,
            tenantId: $this->tenant->id,
            occurredAt: $occurredAt,
        ));
    }
}
