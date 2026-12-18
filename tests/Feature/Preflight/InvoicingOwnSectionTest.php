<?php

declare(strict_types=1);

namespace Tests\Feature\Preflight;

use App\Preflight\CheckResult;
use App\Preflight\CheckStatus;
use App\Preflight\Sections\InvoicingOwnSection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

final class InvoicingOwnSectionTest extends TestCase
{
    use InteractsWithTenants;
    use RefreshDatabase;

    public function test_the_default_configuration_without_a_blocked_tenant_passes(): void
    {
        $results = $this->results();

        $this->assertSame(CheckStatus::Ok, $results['invoicing-own-deadlines']->status);
        $this->assertSame(CheckStatus::Ok, $results['invoicing-own-blocked']->status);
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidThresholds')]
    public function test_an_invalid_threshold_fails_the_preflight(array $override, string $key): void
    {
        config(['invoicing-own.deadlines' => [...config('invoicing-own.deadlines'), ...$override]]);

        $result = $this->results()['invoicing-own-deadlines'];

        $this->assertSame(CheckStatus::Fail, $result->status);
        $this->assertStringContainsString($key, $result->message);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidThresholds(): iterable
    {
        yield 'text' => [['block_hours' => 'soon'], 'block_hours'];
        yield 'zero' => [['stuck_hours' => 0], 'stuck_hours'];
        yield 'wrong order' => [['stuck_hours' => 30], 'stuck_hours'];
        yield 'at the authority limit' => [['urgent_hours' => 48], 'urgent_hours'];
        yield 'too many rejected days' => [['rejected_working_days' => 11], 'rejected_working_days'];
    }

    public function test_a_blocked_tenant_is_a_warning(): void
    {
        [$tenantId] = $this->tenantWithMember();
        DB::table('invoicing_own_settings')->insert([
            'tenant_id' => $tenantId,
            'issuance_blocked_at' => now(),
            'issuance_block_reason' => 'reporting_overdue',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = $this->results()['invoicing-own-blocked'];

        $this->assertSame(CheckStatus::Warn, $result->status);
        $this->assertStringContainsString('1 tenant(s)', $result->message);
    }

    /**
     * @return array<string, CheckResult>
     */
    private function results(): array
    {
        $results = [];

        foreach ($this->app->make(InvoicingOwnSection::class)->results() as $result) {
            $results[$result->id] = $result;
        }

        return $results;
    }
}
