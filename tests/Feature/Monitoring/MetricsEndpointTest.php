<?php

declare(strict_types=1);

namespace Tests\Feature\Monitoring;

use App\Monitoring\ExceptionCounter;
use App\Monitoring\SchedulerHeartbeat;
use FountainTrade\InvoicingOwn\Contracts\OwnOperations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class MetricsEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'queue.default' => 'database',
            'health.token' => 'health-token-for-tests',
            'monitoring.queues' => ['critical', 'invoicing'],
            'monitoring.version' => '2.0.1',
        ]);
    }

    public function test_it_is_closed_to_the_public_network(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->getJson('/health/metrics')
            ->assertNotFound();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->getJson('/health/metrics', ['X-Health-Token' => 'health-token-for-tests'])
            ->assertOk();
    }

    public function test_it_reports_the_queue_depth_per_queue_and_the_failed_jobs(): void
    {
        $this->addJob('critical', reserved: false, available: time() - 5);
        $this->addJob('critical', reserved: true, available: time() - 5);
        $this->addJob('invoicing', reserved: false, available: time() + 600);
        $this->addJob('mail', reserved: false, available: time() - 5);
        DB::table('failed_jobs')->insert(['uuid' => 'f-1', 'connection' => 'database', 'queue' => 'critical', 'payload' => '{}', 'exception' => 'x', 'failed_at' => now()]);

        $this->getJson('/health/metrics')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('version', '2.0.1')
            ->assertJsonPath('queues.critical', ['pending' => 1, 'delayed' => 0, 'reserved' => 1])
            ->assertJsonPath('queues.invoicing', ['pending' => 0, 'delayed' => 1, 'reserved' => 0])
            ->assertJsonMissingPath('queues.mail')
            ->assertJsonPath('failed_jobs', 1);
    }

    public function test_the_scheduler_heartbeat_age_is_reported(): void
    {
        $this->getJson('/health/metrics')->assertJsonPath('scheduler_heartbeat_age_seconds', null);

        $this->assertSame(0, Artisan::call('ft:monitor:heartbeat'));

        $age = $this->getJson('/health/metrics')->json('scheduler_heartbeat_age_seconds');
        $this->assertIsInt($age);
        $this->assertLessThan(5, $age);
        $this->assertNotNull(Cache::get(SchedulerHeartbeat::KEY));
    }

    public function test_reported_exceptions_are_counted_in_the_window(): void
    {
        $counter = $this->app->make(ExceptionCounter::class);
        $counter->record(new RuntimeException('a'));
        $counter->record(new RuntimeException('b'));

        $this->assertSame(2, $counter->lastMinutes(5));

        $this->getJson('/health/metrics')
            ->assertJsonPath('exceptions.window_minutes', 5)
            ->assertJsonPath('exceptions.count', 2);
    }

    public function test_the_prometheus_format_lists_the_same_numbers(): void
    {
        $this->addJob('critical', reserved: false, available: time() - 5);

        $response = $this->get('/health/metrics?format=prometheus')->assertOk();

        $body = $response->getContent();
        $this->assertStringContainsString('ft_queue_jobs{queue="critical",state="pending"} 1', (string) $body);
        $this->assertStringContainsString('ft_failed_jobs 0', (string) $body);
        $this->assertStringContainsString('ft_exceptions_window{minutes="5"} 0', (string) $body);
        $this->assertStringStartsWith('text/plain', (string) $response->headers->get('Content-Type'));
    }

    public function test_the_own_invoicer_metrics_are_reported_without_tenant_data(): void
    {
        $response = $this->getJson('/health/metrics')
            ->assertOk()
            ->assertJsonPath('invoicing.window_hours', 24)
            ->assertJsonPath('invoicing.tax_reports.pending', 0)
            ->assertJsonPath('invoicing.tax_reports.oldest_pending_age_seconds', null)
            ->assertJsonPath('invoicing.tax_reports.halted', 0)
            ->assertJsonPath('invoicing.issue_to_accepted_seconds.samples', 0)
            ->assertJsonPath('invoicing.pdf.pending', 0)
            ->assertJsonPath('invoicing.pdf.alert_after_seconds', 900)
            ->assertJsonPath('invoicing.nav.breaker_open', false)
            ->assertJsonPath('invoicing.nav.operations', [])
            ->assertJsonPath('invoicing.delivery.bounce_rate_percent', null);

        $this->assertStringNotContainsString('tenant_id', (string) $response->getContent());
        $this->assertTrue(Cache::has('monitoring:invoicing-operations'));
    }

    public function test_the_own_invoicer_metrics_are_cached_for_a_minute(): void
    {
        $this->getJson('/health/metrics')->assertJsonPath('invoicing.tax_reports.rejected', 0);
        Cache::put('monitoring:invoicing-operations', ['window_hours' => 99], 60);

        $this->getJson('/health/metrics')->assertOk()->assertJsonPath('invoicing.window_hours', 99);
    }

    public function test_a_failing_own_invoicer_source_does_not_break_the_endpoint(): void
    {
        $this->app->bind(OwnOperations::class, static fn (): never => throw new RuntimeException('unavailable'));

        $this->getJson('/health/metrics')
            ->assertOk()
            ->assertJsonPath('version', '2.0.1')
            ->assertJsonMissingPath('invoicing');
    }

    public function test_the_prometheus_format_lists_the_own_invoicer_numbers(): void
    {
        $body = (string) $this->get('/health/metrics?format=prometheus')->assertOk()->getContent();

        $this->assertStringContainsString('ft_invoicing_tax_reports{state="pending"} 0', $body);
        $this->assertStringContainsString('ft_invoicing_tax_reports{state="halted"} 0', $body);
        $this->assertStringContainsString('ft_invoicing_pending_pdfs 0', $body);
        $this->assertStringContainsString('ft_invoicing_nav_breaker_open 0', $body);
        $this->assertStringContainsString('ft_invoicing_deliveries{outcome="bounced"} 0', $body);
        $this->assertStringNotContainsString('ft_invoicing_pending_pdf_oldest_age_seconds', $body);
    }

    public function test_the_metrics_hold_no_secret_looking_data(): void
    {
        $body = (string) $this->getJson('/health/metrics')->getContent();

        $this->assertDoesNotMatchRegularExpression('/password|secret|token|key/i', $body);
    }

    private function addJob(string $queue, bool $reserved, int $available): void
    {
        DB::table('jobs')->insert([
            'queue' => $queue,
            'payload' => '{}',
            'attempts' => $reserved ? 1 : 0,
            'reserved_at' => $reserved ? time() : null,
            'available_at' => $available,
            'created_at' => time(),
        ]);
    }
}
