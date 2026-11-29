<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Privacy;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ConsentRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_prune_command_deletes_entries_older_than_the_retention_window(): void
    {
        $this->record(CarbonImmutable::now()->subDays(100));
        $this->record(CarbonImmutable::now()->subDay());

        $this->assertSame(0, Artisan::call('ft:consent:prune', ['--days' => 30]));

        $this->assertSame(1, DB::table('core_consent_logs')->count());
    }

    public function test_the_dry_run_only_reports_the_entries(): void
    {
        $this->record(CarbonImmutable::now()->subDays(100));

        $this->assertSame(0, Artisan::call('ft:consent:prune', ['--days' => 30, '--dry-run' => true]));
        $this->assertStringContainsString('Would delete 1 consent log entries', Artisan::output());

        $this->assertSame(1, DB::table('core_consent_logs')->count());
    }

    public function test_the_configured_retention_window_is_used_by_default(): void
    {
        config(['core_privacy.consent_retention_days' => 10]);
        $this->record(CarbonImmutable::now()->subDays(20));
        $this->record(CarbonImmutable::now()->subDay());

        $this->assertSame(0, Artisan::call('ft:consent:prune'));

        $this->assertSame(1, DB::table('core_consent_logs')->count());
    }

    public function test_it_keeps_everything_when_retention_is_disabled(): void
    {
        config(['core_privacy.consent_retention_days' => 0]);
        $this->record(CarbonImmutable::now()->subYears(3));

        $this->assertSame(0, Artisan::call('ft:consent:prune'));
        $this->assertStringContainsString('retention is disabled', Artisan::output());
        $this->assertSame(1, DB::table('core_consent_logs')->count());
    }

    private function record(CarbonImmutable $createdAt): void
    {
        DB::table('core_consent_logs')->insert([
            'tenant_id' => null,
            'user_id' => null,
            'visitor_id' => 'visitor',
            'categories' => json_encode(['necessary' => true, 'analytics' => false, 'marketing' => false]),
            'policy_version' => '2026-11',
            'source' => 'banner',
            'ip_hash' => null,
            'user_agent' => null,
            'created_at' => $createdAt->format('Y-m-d H:i:s'),
        ]);
    }
}
