<?php

declare(strict_types=1);

namespace Tests\Feature\Preflight;

use App\Preflight\CheckResult;
use App\Preflight\CheckStatus;
use App\Preflight\Sections\InvoicingOperationsSection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class InvoicingOperationsSectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_default_configuration_passes_every_check(): void
    {
        foreach ($this->results() as $result) {
            $this->assertSame(CheckStatus::Ok, $result->status, $result->id.': '.$result->message);
        }

        $this->assertCount(5, $this->results());
    }

    public function test_the_production_consistency_covers_ok_warn_and_fail(): void
    {
        $this->assertSame(CheckStatus::Ok, $this->checkResult('invoicing-nav-production-consistency')->status);

        config(['invoicing-hu.nav.production_enabled' => true, 'invoicing.nav.software.id' => 'VENDOLUM-OWN-00001']);
        $this->assertSame(CheckStatus::Warn, $this->checkResult('invoicing-nav-production-consistency')->status);

        $this->enablePlatformFlag('invoicing-hu.nav-production');
        $both = $this->checkResult('invoicing-nav-production-consistency');
        $this->assertSame(CheckStatus::Warn, $both->status);
        $this->assertStringContainsString('TD31', $both->message);

        config(['invoicing-hu.nav.production_enabled' => false]);
        $flagOnly = $this->checkResult('invoicing-nav-production-consistency');
        $this->assertSame(CheckStatus::Warn, $flagOnly->status);
        $this->assertStringContainsString('no effect', $flagOnly->message);

        config(['invoicing-hu.nav.production_enabled' => true, 'invoicing.nav.software.id' => 'FOUNTAINTRADE-2000']);
        $this->assertSame(CheckStatus::Fail, $this->checkResult('invoicing-nav-production-consistency')->status);

        config(['invoicing.nav.software.id' => 'too-short']);
        $this->assertSame(CheckStatus::Fail, $this->checkResult('invoicing-nav-production-consistency')->status);
    }

    public function test_the_nav_limits_cover_ok_warn_and_fail(): void
    {
        $this->assertSame(CheckStatus::Ok, $this->checkResult('invoicing-nav-limits')->status);

        config(['invoicing-hu.nav.breaker.threshold' => 11]);
        $this->assertSame(CheckStatus::Warn, $this->checkResult('invoicing-nav-limits')->status);

        config(['invoicing-hu.nav.breaker.threshold' => 3, 'invoicing-hu.nav.breaker.probe_seconds' => 301]);
        $this->assertSame(CheckStatus::Warn, $this->checkResult('invoicing-nav-limits')->status);
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidLimits')]
    public function test_an_invalid_nav_limit_fails_and_names_the_setting(array $override, string $key): void
    {
        config($override);

        $result = $this->checkResult('invoicing-nav-limits');

        $this->assertSame(CheckStatus::Fail, $result->status);
        $this->assertStringContainsString($key, $result->message);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidLimits(): iterable
    {
        yield 'zero rate' => [['invoicing-hu.nav.requests_per_second' => 0], 'requests_per_second'];
        yield 'text threshold' => [['invoicing-hu.nav.breaker.threshold' => 'many'], 'breaker.threshold'];
        yield 'huge window' => [['invoicing-hu.nav.breaker.window_seconds' => 100000], 'window_seconds'];
        yield 'incoming window above the NAV limit' => [['invoicing-hu.incoming.window_days' => 36], 'incoming.window_days'];
    }

    public function test_the_payload_disk_covers_ok_warn_and_fail(): void
    {
        $this->assertSame(CheckStatus::Ok, $this->checkResult('invoicing-nav-payload-disk')->status);

        config(['invoicing-hu.nav.payload_disk' => 'local', 'app.env' => 'testing']);
        $this->assertSame(CheckStatus::Warn, $this->checkResult('invoicing-nav-payload-disk')->status);

        config(['app.env' => 'production']);
        $failed = $this->checkResult('invoicing-nav-payload-disk');
        $this->assertSame(CheckStatus::Fail, $failed->status);
        $this->assertStringContainsString('local', $failed->message);

        config(['invoicing-hu.nav.payload_disk' => 's3', 'invoicing-hu.incoming.disk' => 'local']);
        $this->assertSame(CheckStatus::Fail, $this->checkResult('invoicing-nav-payload-disk')->status);
    }

    public function test_the_delivery_webhook_covers_ok_warn_and_fail(): void
    {
        $this->assertSame(CheckStatus::Ok, $this->checkResult('invoicing-delivery-webhook')->status);

        $this->enablePlatformFlag('invoicing.delivery-email');
        config(['mail.default' => 'log']);
        $this->assertSame(CheckStatus::Warn, $this->checkResult('invoicing-delivery-webhook')->status);

        config(['mail.default' => 'resend', 'services.resend.webhook_secret' => '']);
        $this->assertSame(CheckStatus::Fail, $this->checkResult('invoicing-delivery-webhook')->status);

        config(['services.resend.webhook_secret' => 'not-a-signing-secret']);
        $this->assertSame(CheckStatus::Warn, $this->checkResult('invoicing-delivery-webhook')->status);

        config(['services.resend.webhook_secret' => 'whsec_abcdef']);
        $ok = $this->checkResult('invoicing-delivery-webhook');
        $this->assertSame(CheckStatus::Ok, $ok->status);
        $this->assertStringNotContainsString('abcdef', $ok->message);
    }

    public function test_the_pending_pdf_alert_covers_ok_warn_and_fail(): void
    {
        $this->assertSame(CheckStatus::Ok, $this->checkResult('invoicing-own-pdf-alert')->status);

        config(['invoicing-own.pdf.pending_alert_minutes' => 90]);
        $this->assertSame(CheckStatus::Warn, $this->checkResult('invoicing-own-pdf-alert')->status);

        config(['invoicing-own.pdf.pending_alert_minutes' => 1, 'invoicing-own.pdf.pending_min_age_seconds' => 60]);
        $this->assertSame(CheckStatus::Warn, $this->checkResult('invoicing-own-pdf-alert')->status);

        config(['invoicing-own.pdf.pending_alert_minutes' => 0]);
        $this->assertSame(CheckStatus::Fail, $this->checkResult('invoicing-own-pdf-alert')->status);

        config(['invoicing-own.pdf.pending_alert_minutes' => 15, 'invoicing-own.pdf.pending_min_age_seconds' => 'soon']);
        $this->assertSame(CheckStatus::Fail, $this->checkResult('invoicing-own-pdf-alert')->status);
    }

    private function enablePlatformFlag(string $flag): void
    {
        $this->enableFeature($flag);
    }

    private function checkResult(string $id): CheckResult
    {
        return $this->results()[$id] ?? $this->fail('Missing check '.$id);
    }

    /**
     * @return array<string, CheckResult>
     */
    private function results(): array
    {
        $results = [];

        foreach ($this->app->make(InvoicingOperationsSection::class)->results() as $result) {
            $results[$result->id] = $result;
        }

        return $results;
    }
}
