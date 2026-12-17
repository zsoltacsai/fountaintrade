<?php

declare(strict_types=1);

namespace Tests\Feature\Preflight;

use App\Health\HealthCheck;
use App\Health\ReadinessProbe;
use App\Monitoring\SchedulerHeartbeat;
use App\Preflight\Storage\AppFilesProbe;
use App\Preflight\Storage\Exposure;
use App\Preflight\Storage\ProbeOutcome;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SeedsCoreVatReferenceData;
use Tests\TestCase;

final class GoLivePreflightTest extends TestCase
{
    use RefreshDatabase;
    use SeedsCoreVatReferenceData;

    private string $statusDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->statusDirectory = sys_get_temp_dir().'/ft-preflight-'.bin2hex(random_bytes(6));
        mkdir($this->statusDirectory, 0777, true);

        $this->seedCoreVatReferenceData();
        $this->configureHealthyProduction();
        $this->writeHostStatus();
        $this->app->make(SchedulerHeartbeat::class)->beat();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->statusDirectory.'/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->statusDirectory);

        parent::tearDown();
    }

    public function test_a_healthy_production_configuration_passes_without_warnings(): void
    {
        [$exit, $report] = $this->preflight(['--strict' => true]);

        $this->assertSame(0, $exit);
        $this->assertTrue($report['passed']);
        $this->assertSame(0, $report['counts']['warn']);
        $this->assertSame(0, $report['counts']['fail']);
        $this->assertSame('ok', $this->statusOf($report, 'app-url'));
        $this->assertSame('ok', $this->statusOf($report, 'host-backup'));
        $this->assertSame('ok', $this->statusOf($report, 'reference-data'));
    }

    public function test_a_real_software_id_passes_and_the_placeholder_only_warns_outside_production(): void
    {
        [, $report] = $this->preflight();

        $this->assertSame('ok', $this->statusOf($report, 'invoicing-nav-software-id'));

        config(['app.env' => 'staging', 'invoicing.nav.software.id' => 'FOUNTAINTRADE-2000']);

        [, $report] = $this->preflight();

        $this->assertSame('warn', $this->statusOf($report, 'invoicing-nav-software-id'));
    }

    public function test_the_text_output_lists_every_check_and_a_summary(): void
    {
        $this->artisan('ft:preflight')
            ->expectsOutputToContain('OK   app-env: APP_ENV is production.')
            ->expectsOutputToContain('preflight: ')
            ->assertSuccessful();
    }

    /**
     * @param  array<string, mixed>  $config
     */
    #[DataProvider('blockingConfigurations')]
    public function test_a_blocking_misconfiguration_fails_the_preflight(array $config, string $check): void
    {
        config($config);

        [$exit, $report] = $this->preflight();

        $this->assertSame(1, $exit);
        $this->assertFalse($report['passed']);
        $this->assertSame('fail', $this->statusOf($report, $check));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function blockingConfigurations(): array
    {
        return [
            'not production' => [['app.env' => 'local'], 'app-env'],
            'own issuance on in production with the draft declarations' => [['invoicing-own.issuance_enabled' => true, 'invoicing-own.declarations_version' => '2026-12-14-draft', 'invoicing-own.approved_declarations_versions' => ['2026-12-14-draft']], 'invoicing-own-declarations'],
            'own issuance on in production with an unlisted declarations version' => [['invoicing-own.issuance_enabled' => true, 'invoicing-own.declarations_version' => '2027-01-10', 'invoicing-own.approved_declarations_versions' => []], 'invoicing-own-declarations'],
            'own issuance on without the PDF download hardening' => [['invoicing-own.issuance_enabled' => true, 'invoicing-own.declarations_version' => '2027-01-10', 'invoicing-own.approved_declarations_versions' => ['2027-01-10'], 'invoicing-own.numbering_confirmed' => true, 'invoicing-own.pdf_download_hardened' => false], 'invoicing-own-download-hardening'],
            'own issuance on without a PDF work directory' => [['invoicing-own.issuance_enabled' => true, 'invoicing-own.declarations_version' => '2027-01-10', 'invoicing-own.approved_declarations_versions' => ['2027-01-10'], 'invoicing-own.numbering_confirmed' => true, 'invoicing-own.pdf_download_hardened' => true, 'invoicing-own.pdf.work_directory' => ''], 'invoicing-own-pdf-directories'],
            'own issuance on in production without the accountant-confirmed numbering' => [['invoicing-own.issuance_enabled' => true, 'invoicing-own.declarations_version' => '2027-01-10', 'invoicing-own.approved_declarations_versions' => ['2027-01-10'], 'invoicing-own.numbering_confirmed' => false], 'invoicing-own-numbering'],
            'debug on' => [['app.debug' => true], 'app-debug'],
            'http url' => [['app.url' => 'http://vendolum.com'], 'app-url'],
            'localhost url' => [['app.url' => 'https://localhost'], 'app-url'],
            'ip url' => [['app.url' => 'https://203.0.113.10'], 'app-url'],
            'reserved domain url' => [['app.url' => 'https://app.fountaintrade.test'], 'app-url'],
            'missing key' => [['app.key' => ''], 'app-key'],
            'short key' => [['app.key' => 'base64:'.base64_encode('short')], 'app-key'],
            'key longer than the cipher accepts' => [['app.key' => 'base64:'.base64_encode(str_repeat('a', 33))], 'app-key'],
            'upper case http scheme' => [['app.url' => 'HTTP://vendolum.com'], 'app-url'],
            'smtp port beyond the range' => [['mail.mailers.smtp.port' => 65536], 'mail-smtp-port'],
            'no platform admins' => [['platform.admins' => []], 'platform-admins'],
            'log mailer' => [['mail.default' => 'log'], 'mail-mailer'],
            'local smtp host' => [['mail.mailers.smtp.host' => 'mailpit'], 'mail-smtp-host'],
            'bad smtp port' => [['mail.mailers.smtp.port' => 0], 'mail-smtp-port'],
            'reserved from address' => [['mail.from.address' => 'noreply@fountaintrade.test'], 'mail-from'],
            'empty from address' => [['mail.from.address' => ''], 'mail-from'],
            'framework default from address' => [['mail.from.address' => 'hello@example.com'], 'mail-from'],
            'example org from address' => [['mail.from.address' => 'noreply@example.org'], 'mail-from'],
            'example subdomain from address' => [['mail.from.address' => 'noreply@mail.example.com'], 'mail-from'],
            'example country domain from address' => [['mail.from.address' => 'noreply@example.co.uk'], 'mail-from'],
            'misspelled billing mode' => [['billing.mode' => 'Live'], 'billing-mode'],
            'live mode with the fake provider' => [['billing.mode' => 'live', 'billing.payment_provider' => 'fake'], 'billing-mode'],
            'real provider without webhook secrets' => [['billing.payment_provider' => 'stripe', 'billing.webhook_secrets' => []], 'billing-webhook-secrets'],
            'local filesystem' => [['filesystems.default' => 'local'], 'filesystem-default'],
            'synchronous queue' => [['queue.default' => 'sync'], 'queue-connection'],
            'redis retry_after below the longest job timeout' => [['queue.connections.redis.retry_after' => 90], 'queue-retry-after'],
            'worker timeout above the redis retry_after' => [['queue.connections.redis.retry_after' => 3900, 'queues.worker_timeout' => 4000], 'queue-retry-after'],
            'resend without a key' => [self::resend(['services.resend.key' => '']), 'mail-resend-key'],
            'resend with a blank key' => [self::resend(['services.resend.key' => '   ']), 'mail-resend-key'],
            'resend over plain http' => [self::resend(['services.resend.base_url' => 'http://api.resend.com']), 'mail-resend-endpoint'],
            'resend without a from address' => [self::resend(['mail.from.address' => '']), 'mail-resend-from-domain'],
            'resend from the shared test domain' => [self::resend(['mail.from.address' => 'onboarding@resend.dev']), 'mail-resend-from-domain'],
            'resend from a reserved domain' => [self::resend(['mail.from.address' => 'noreply@fountaintrade.test']), 'mail-from'],
            'billingo issuance towards a foreign host' => [['invoicing-billingo.issuance_enabled' => true, 'invoicing-billingo.base_url' => 'https://billingo.example.org/v3'], 'invoicing-billingo-endpoint'],
            'billingo issuance over plain http' => [['invoicing-billingo.issuance_enabled' => true, 'invoicing-billingo.base_url' => 'http://api.billingo.hu/v3'], 'invoicing-billingo-endpoint'],
            'platform retention of zero years' => [['invoicing.retention.platform_years' => '0'], 'invoicing-platform-retention-years'],
            'platform retention of negative years' => [['invoicing.retention.platform_years' => '-3'], 'invoicing-platform-retention-years'],
            'platform retention that is not a number' => [['invoicing.retention.platform_years' => 'thirteen'], 'invoicing-platform-retention-years'],
            'platform retention that is empty' => [['invoicing.retention.platform_years' => ''], 'invoicing-platform-retention-years'],
            'tenant export window of zero days' => [['invoicing.retention.tenant_export_days' => '0'], 'invoicing-tenant-export-window'],
            'tenant export window that is not a number' => [['invoicing.retention.tenant_export_days' => 'soon'], 'invoicing-tenant-export-window'],
            'tenant export window that is empty' => [['invoicing.retention.tenant_export_days' => ''], 'invoicing-tenant-export-window'],
            'platform tenant that is not a number' => [['invoicing.retention.platform_tenant_id' => 'abc'], 'invoicing-platform-tenant'],
            'platform tenant of zero' => [['invoicing.retention.platform_tenant_id' => '0'], 'invoicing-platform-tenant'],
            'object lock switch that is not a boolean' => [['invoicing.retention.object_lock.enabled' => 'yes'], 'invoicing-object-lock'],
            'object lock with an unknown mode' => [['invoicing.retention.object_lock.enabled' => true, 'invoicing.retention.object_lock.mode' => 'WORM', 'invoicing.retention.platform_tenant_id' => 1], 'invoicing-object-lock'],
            'object lock without a platform tenant' => [['invoicing.retention.object_lock.enabled' => true, 'invoicing.retention.platform_tenant_id' => null], 'invoicing-object-lock'],
            'issuance on without a platform tenant' => [['invoicing-billingo.issuance_enabled' => true, 'invoicing.retention.platform_tenant_id' => null], 'invoicing-platform-tenant'],
            'NAV software id of seventeen characters' => [['invoicing.nav.software.id' => 'FOUNTAINTRADE-200'], 'invoicing-nav-software-id'],
            'NAV software id with lower case letters' => [['invoicing.nav.software.id' => 'fountaintrade-2000'], 'invoicing-nav-software-id'],
            'NAV software id of nineteen characters' => [['invoicing.nav.software.id' => 'FOUNTAINTRADE-20000'], 'invoicing-nav-software-id'],
            'NAV software id with a forbidden character' => [['invoicing.nav.software.id' => 'FOUNTAINTRADE_2000'], 'invoicing-nav-software-id'],
            'NAV software id that is still the placeholder in production' => [['invoicing.nav.software.id' => 'FOUNTAINTRADE-2000'], 'invoicing-nav-software-id'],
            'NAV software id that is empty' => [['invoicing.nav.software.id' => ''], 'invoicing-nav-software-id'],
            'NAV software contact that is not an e-mail address' => [['invoicing.nav.software.dev_contact' => 'support'], 'invoicing-nav-software-contact'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private static function resend(array $overrides = []): array
    {
        return [...['mail.default' => 'resend', 'services.resend.key' => 're_preflight_key', 'services.resend.base_url' => 'https://api.resend.com', 'services.resend.webhook_secret' => 'whsec_'.'cHJlZmxpZ2h0'], ...$overrides];
    }

    /**
     * @param  array<string, mixed>  $config
     */
    #[DataProvider('warningConfigurations')]
    public function test_a_decision_item_warns_and_only_strict_mode_fails_on_it(array $config, string $check): void
    {
        config($config);

        [$exit, $report] = $this->preflight();
        [$strictExit, $strictReport] = $this->preflight(['--strict' => true]);

        $this->assertSame(0, $exit);
        $this->assertTrue($report['passed']);
        $this->assertSame('warn', $this->statusOf($report, $check));
        $this->assertSame(1, $strictExit);
        $this->assertFalse($strictReport['passed']);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function warningConfigurations(): array
    {
        return [
            'legal documents not reviewed' => [['legal.reviewed' => false], 'legal-reviewed'],
            'billingo issuance on' => [['invoicing-billingo.issuance_enabled' => true, 'invoicing.retention.platform_tenant_id' => 1], 'invoicing-billingo-issuance'],
            'own issuance on' => [['invoicing-own.issuance_enabled' => true, 'invoicing-own.declarations_version' => '2027-01-10', 'invoicing-own.approved_declarations_versions' => ['2027-01-10'], 'invoicing-own.numbering_confirmed' => true, 'invoicing-own.pdf_download_hardened' => true], 'invoicing-own-issuance'],
            'issuance on without the object lock' => [['invoicing-billingo.issuance_enabled' => true, 'invoicing.retention.platform_tenant_id' => 1, 'invoicing.retention.object_lock.enabled' => false], 'invoicing-object-lock'],
            'development invoice issuer on' => [['invoicing.development_issuer.enabled' => true], 'invoicing-development-issuer'],
            'unfilled provider placeholder' => [['legal.variables' => ['provider.legal_name' => '[A szolgáltató teljes neve]']], 'legal-placeholders'],
            'no health token' => [['health.token' => null], 'health-token'],
            'development version' => [['monitoring.version' => 'dev'], 'release-version'],
            'no update signing key' => [['updates.signing_key' => null], 'update-signing-key'],
            'error reporting off' => [['error-reporting.dsn' => null], 'error-reporting'],
            'no support address' => [['platform.support_email' => null], 'support-contact'],
            'invalid support address' => [['platform.support_email' => 'not-an-address'], 'support-contact'],
            'support address with a query parameter' => [['platform.support_email' => 'a@vendolum.example?bcc=b@vendolum.example'], 'support-contact'],
            'two support addresses' => [['platform.support_email' => 'a@vendolum.example,b@vendolum.example'], 'support-contact'],
            'no smtp credentials' => [['mail.mailers.smtp.username' => null], 'mail-smtp-credentials'],
            'resend key in an unknown format' => [self::resend(['services.resend.key' => 'not-a-resend-key']), 'mail-resend-key-format'],
            'invalid platform admin entry' => [['platform.admins' => ['owner@example.org', 'not-an-address']], 'platform-admins'],
            'live billing mode' => [['billing.mode' => 'live', 'billing.payment_provider' => 'stripe', 'billing.stripe.secret_key' => 'sk_live_abc', 'billing.stripe.product_id' => 'prod_sentinel', 'billing.stripe.api_version' => '2025-09-30.clover', 'billing.webhook_secrets' => ['whsec-sentinel']], 'billing-mode'],
            'short identity key' => [['billing.identity_key' => 'short'], 'billing-identity-key'],
            'production nav endpoint' => [['services.nav.base_url' => 'https://api.onlineszamla.nav.gov.hu/invoiceService/v3'], 'nav-invoice-endpoint'],
            'nav receipt production switch' => [['receipt-data.production_enabled' => true], 'nav-receipt-production'],
        ];
    }

    public function test_a_complete_resend_configuration_passes_without_smtp_checks(): void
    {
        config(self::resend());

        [$exit, $report] = $this->preflight(['--strict' => true]);

        $this->assertSame(0, $exit);

        foreach (['mail-mailer', 'mail-resend-key', 'mail-resend-key-format', 'mail-resend-endpoint', 'mail-resend-from-domain', 'mail-from'] as $check) {
            $this->assertSame('ok', $this->statusOf($report, $check));
        }

        $this->assertNull($this->findCheck($report, 'mail-smtp-host'));
    }

    public function test_a_sender_domain_that_only_contains_the_word_example_is_accepted(): void
    {
        config(['mail.from.address' => 'noreply@counterexample.com']);

        $this->assertSame('ok', $this->statusOf($this->preflight()[1], 'mail-from'));
    }

    public function test_an_empty_resend_key_gets_no_format_verdict(): void
    {
        config(self::resend(['services.resend.key' => '']));

        $report = $this->preflight()[1];

        $this->assertSame('fail', $this->statusOf($report, 'mail-resend-key'));
        $this->assertNull($this->findCheck($report, 'mail-resend-key-format'));
    }

    public function test_the_resend_checks_do_not_run_for_another_mailer(): void
    {
        config(['services.resend.key' => '']);

        $this->assertNull($this->findCheck($this->preflight()[1], 'mail-resend-key'));
    }

    public function test_the_own_declarations_check_passes_with_an_approved_version_and_when_issuance_is_closed(): void
    {
        [, $closed] = $this->preflight();
        $this->assertSame('ok', $this->statusOf($closed, 'invoicing-own-declarations'));

        config(['invoicing-own.issuance_enabled' => true, 'invoicing-own.declarations_version' => '2027-01-10', 'invoicing-own.approved_declarations_versions' => ['2027-01-10']]);
        [, $approved] = $this->preflight();
        $this->assertSame('ok', $this->statusOf($approved, 'invoicing-own-declarations'));
    }

    public function test_the_own_pdf_checks_pass_when_issuance_is_closed_and_when_the_gate_and_directories_are_in_order(): void
    {
        [, $closed] = $this->preflight();
        $this->assertSame('ok', $this->statusOf($closed, 'invoicing-own-download-hardening'));
        $this->assertSame('ok', $this->statusOf($closed, 'invoicing-own-pdf-directories'));

        config(['invoicing-own.issuance_enabled' => true, 'invoicing-own.pdf_download_hardened' => true]);
        [, $open] = $this->preflight();
        $this->assertSame('ok', $this->statusOf($open, 'invoicing-own-download-hardening'));
        $this->assertSame('ok', $this->statusOf($open, 'invoicing-own-pdf-directories'));
    }

    public function test_the_own_numbering_check_passes_when_confirmed_and_when_issuance_is_closed(): void
    {
        [, $closed] = $this->preflight();
        $this->assertSame('ok', $this->statusOf($closed, 'invoicing-own-numbering'));

        config(['invoicing-own.issuance_enabled' => true, 'invoicing-own.numbering_confirmed' => true]);
        [, $confirmed] = $this->preflight();
        $this->assertSame('ok', $this->statusOf($confirmed, 'invoicing-own-numbering'));
    }

    public function test_billingo_issuance_is_closed_by_default_and_the_report_carries_no_credentials(): void
    {
        config(['invoicing-billingo.issuance_enabled' => false]);

        [, $report] = $this->preflight();

        $this->assertSame('ok', $this->statusOf($report, 'invoicing-billingo-issuance'));
        $this->assertSame('ok', $this->statusOf($report, 'invoicing-billingo-endpoint'));
        $this->assertSame('ok', $this->statusOf($report, 'invoicing-development-issuer'));
        $this->assertStringNotContainsString('api_key', json_encode($report, JSON_THROW_ON_ERROR));
    }

    public function test_the_platform_retention_checks_pass_with_the_default_years_and_a_valid_or_unneeded_tenant(): void
    {
        config(['invoicing-billingo.issuance_enabled' => false, 'invoicing.retention.platform_tenant_id' => null]);

        $report = $this->preflight()[1];

        $this->assertSame('ok', $this->statusOf($report, 'invoicing-platform-retention-years'));
        $this->assertSame('ok', $this->statusOf($report, 'invoicing-tenant-export-window'));
        $this->assertSame('ok', $this->statusOf($report, 'invoicing-platform-tenant'));

        config(['invoicing-billingo.issuance_enabled' => true, 'invoicing.retention.platform_tenant_id' => '7']);

        $this->assertSame('ok', $this->statusOf($this->preflight()[1], 'invoicing-platform-tenant'));

        config(['invoicing.retention.object_lock.enabled' => true, 'invoicing.retention.object_lock.mode' => 'COMPLIANCE']);

        $this->assertSame('ok', $this->statusOf($this->preflight()[1], 'invoicing-object-lock'));
    }

    public function test_an_upper_case_https_scheme_is_accepted(): void
    {
        config(['app.url' => 'HTTPS://vendolum.com']);

        $this->assertSame('ok', $this->statusOf($this->preflight()[1], 'app-url'));
    }

    public function test_an_unfilled_english_placeholder_is_reported_with_its_locale(): void
    {
        config(['legal.variables_by_locale' => ['en' => ['provider.legal_name' => '[Provider legal name]', 'customer.legal_name' => '[Customer legal name]']]]);

        [, $report] = $this->preflight();

        $this->assertSame('warn', $this->statusOf($report, 'legal-placeholders'));
        $this->assertStringContainsString('en:provider.legal_name', $this->messageOf($report, 'legal-placeholders'));
        $this->assertStringNotContainsString('customer.legal_name', $this->messageOf($report, 'legal-placeholders'));
    }

    public function test_more_placeholders_than_the_listing_limit_are_counted_and_truncated(): void
    {
        $variables = [];

        foreach (range(1, 9) as $number) {
            $variables["provider.field_{$number}"] = '[placeholder]';
        }

        config(['legal.variables' => $variables]);

        [, $report] = $this->preflight();
        $message = $this->messageOf($report, 'legal-placeholders');

        $this->assertStringContainsString('9 provider placeholder', $message);
        $this->assertStringContainsString('provider.field_8', $message);
        $this->assertStringNotContainsString('provider.field_9', $message);
        $this->assertStringContainsString(', ...', $message);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    #[DataProvider('stripeConfigurations')]
    public function test_the_stripe_provider_needs_a_key_that_matches_the_billing_mode(array $config, string $expected): void
    {
        config(['billing.payment_provider' => 'stripe', 'billing.webhook_secrets' => ['whsec-sentinel'], 'billing.stripe.product_id' => 'prod_sentinel', 'billing.stripe.api_version' => '2025-09-30.clover', ...$config]);

        [$exit, $report] = $this->preflight();

        $this->assertSame($expected, $this->statusOf($report, 'billing-stripe-key'));
        $this->assertSame($expected === 'fail' ? 1 : 0, $exit);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function stripeConfigurations(): array
    {
        return [
            'no key' => [['billing.stripe.secret_key' => null], 'fail'],
            'not a stripe key' => [['billing.stripe.secret_key' => 'not-a-key'], 'fail'],
            'test key in live mode' => [['billing.mode' => 'live', 'billing.stripe.secret_key' => 'sk_test_abc'], 'fail'],
            'live key in test mode' => [['billing.mode' => 'test', 'billing.stripe.secret_key' => 'sk_live_abc'], 'fail'],
            'matching test key' => [['billing.mode' => 'test', 'billing.stripe.secret_key' => 'rk_test_abc'], 'ok'],
        ];
    }

    #[DataProvider('stripeProducts')]
    public function test_the_stripe_provider_needs_a_product_id_for_plan_changes(?string $product, string $expected): void
    {
        config(['billing.payment_provider' => 'stripe', 'billing.mode' => 'test', 'billing.stripe.secret_key' => 'sk_test_abc', 'billing.webhook_secrets' => ['whsec-sentinel'], 'billing.stripe.product_id' => $product, 'billing.stripe.api_version' => '2025-09-30.clover']);

        [$exit, $report] = $this->preflight();

        $this->assertSame($expected, $this->statusOf($report, 'billing-stripe-product'));
        $this->assertSame($expected === 'fail' ? 1 : 0, $exit);
    }

    /**
     * @return array<string, array{string|null, string}>
     */
    public static function stripeProducts(): array
    {
        return [
            'missing' => [null, 'fail'],
            'empty' => ['', 'fail'],
            'not a product id' => ['price_123', 'fail'],
            'product id' => ['prod_ABC123', 'ok'],
        ];
    }

    #[DataProvider('stripeApiVersions')]
    public function test_the_stripe_provider_needs_the_pinned_api_version(?string $version, string $expected): void
    {
        config(['billing.payment_provider' => 'stripe', 'billing.mode' => 'test', 'billing.stripe.secret_key' => 'sk_test_abc', 'billing.webhook_secrets' => ['whsec-sentinel'], 'billing.stripe.product_id' => 'prod_sentinel', 'billing.stripe.api_version' => $version]);

        [$exit, $report] = $this->preflight();

        $this->assertSame($expected, $this->statusOf($report, 'billing-stripe-api-version'));
        $this->assertSame($expected === 'fail' ? 1 : 0, $exit);
    }

    /**
     * @return array<string, array{string|null, string}>
     */
    public static function stripeApiVersions(): array
    {
        return [
            'missing' => [null, 'fail'],
            'empty' => ['', 'fail'],
            'other version' => ['2020-08-27', 'fail'],
            'pinned version' => ['2025-09-30.clover', 'ok'],
        ];
    }

    public function test_live_billing_needs_the_platform_invoicing_flag_and_a_known_vat_status(): void
    {
        config(['billing.mode' => 'live', 'billing.payment_provider' => 'stripe', 'billing.stripe.secret_key' => 'sk_live_abc', 'billing.stripe.product_id' => 'prod_sentinel', 'billing.stripe.api_version' => '2025-09-30.clover', 'billing.webhook_secrets' => ['whsec-sentinel'], 'billing.platform_vat_status' => 'aam']);

        [, $closed] = $this->preflight();
        $this->assertSame('warn', $this->statusOf($closed, 'billing-live-invoicing'));
        $this->assertSame('ok', $this->statusOf($closed, 'billing-platform-vat-status'));

        $this->enableFeature('billing.platform-invoicing');
        [, $open] = $this->preflight();
        $this->assertSame('ok', $this->statusOf($open, 'billing-live-invoicing'));

        config(['billing.platform_vat_status' => 'unknown']);
        [$exit, $invalid] = $this->preflight();
        $this->assertSame('fail', $this->statusOf($invalid, 'billing-platform-vat-status'));
        $this->assertSame(1, $exit);
    }

    public function test_the_live_invoicing_checks_are_not_reported_in_test_mode(): void
    {
        config(['billing.mode' => 'test']);

        $ids = array_column($this->preflight()[1]['checks'], 'id');

        $this->assertNotContains('billing-live-invoicing', $ids);
        $this->assertNotContains('billing-platform-vat-status', $ids);
    }

    public function test_the_stripe_key_is_not_checked_for_other_providers(): void
    {
        config(['billing.stripe.secret_key' => null]);

        $ids = array_column($this->preflight()[1]['checks'], 'id');

        $this->assertNotContains('billing-stripe-key', $ids);
    }

    public function test_only_the_provider_side_placeholders_are_reported(): void
    {
        config(['legal.variables' => [
            'provider.legal_name' => '[A szolgáltató teljes neve]',
            'customer.legal_name' => '[A Megrendelő teljes neve]',
            'request.reference' => '[Ügyszám]',
        ]]);

        [, $report] = $this->preflight();
        $message = $this->messageOf($report, 'legal-placeholders');

        $this->assertStringContainsString('1 provider placeholder', $message);
        $this->assertStringContainsString('provider.legal_name', $message);
        $this->assertStringNotContainsString('customer.legal_name', $message);
    }

    public function test_the_trial_flag_without_an_identity_key_fails_and_without_the_flag_warns(): void
    {
        config(['billing.identity_key' => null]);

        [, $withoutFlag] = $this->preflight();
        $this->assertSame('warn', $this->statusOf($withoutFlag, 'billing-identity-key'));

        $this->enableFeature('billing.trial');

        [$exit, $withFlag] = $this->preflight();
        $this->assertSame('fail', $this->statusOf($withFlag, 'billing-identity-key'));
        $this->assertSame(1, $exit);
    }

    public function test_an_open_checkout_or_nav_production_flag_warns(): void
    {
        $this->enableFeature('billing.checkout');
        $this->enableFeature('receipt-data.enyugta-production');

        [$exit, $report] = $this->preflight();

        $this->assertSame(0, $exit);
        $this->assertSame('warn', $this->statusOf($report, 'billing-checkout-flag'));
        $this->assertSame('warn', $this->statusOf($report, 'nav-receipt-production'));
        $this->assertStringContainsString('billing.checkout', $this->messageOf($report, 'platform-flags'));
    }

    public function test_a_flag_on_one_tenant_only_does_not_count_as_a_platform_flag(): void
    {
        $this->enableFeature('billing.checkout', FeatureScope::tenant('42'));

        [, $report] = $this->preflight();

        $this->assertSame('ok', $this->statusOf($report, 'billing-checkout-flag'));
    }

    public function test_a_failing_readiness_check_fails_the_preflight(): void
    {
        $this->app->instance(ReadinessProbe::class, new ReadinessProbe([$this->check('database', false), $this->check('redis', true)]));

        [$exit, $report] = $this->preflight();

        $this->assertSame(1, $exit);
        $this->assertSame('fail', $this->statusOf($report, 'readiness-database'));
        $this->assertSame('ok', $this->statusOf($report, 'readiness-redis'));
    }

    public function test_a_missing_or_old_scheduler_heartbeat_is_reported(): void
    {
        $this->app->make('cache.store')->forget(SchedulerHeartbeat::KEY);

        [$exit, $report] = $this->preflight();
        $this->assertSame(1, $exit);
        $this->assertSame('fail', $this->statusOf($report, 'scheduler'));

        $this->app->make(SchedulerHeartbeat::class)->beat();
        $this->travel(200)->seconds();
        $this->assertSame('warn', $this->statusOf($this->preflight()[1], 'scheduler'));

        $this->travel(500)->seconds();
        $this->assertSame('fail', $this->statusOf($this->preflight()[1], 'scheduler'));
    }

    public function test_an_unpublished_host_status_warns_and_a_stale_one_fails(): void
    {
        unlink($this->statusDirectory.'/monitor.json');

        [$exit, $report] = $this->preflight();
        $this->assertSame(0, $exit);
        $this->assertSame('warn', $this->statusOf($report, 'host-monitor'));

        $this->writeHostStatus(updatedAt: gmdate('Y-m-d\TH:i:s\Z', time() - 3600));

        [$staleExit, $stale] = $this->preflight();
        $this->assertSame(1, $staleExit);
        $this->assertSame('fail', $this->statusOf($stale, 'host-monitor'));
    }

    public function test_a_critical_backup_or_a_missing_host_check_is_reported(): void
    {
        $this->writeHostStatus(['backup' => ['status' => 'crit', 'message' => 'no successful full backup recorded'], 'binlog' => ['status' => 'warn', 'message' => '']]);

        [$exit, $report] = $this->preflight();

        $this->assertSame(1, $exit);
        $this->assertSame('fail', $this->statusOf($report, 'host-backup'));
        $this->assertSame('warn', $this->statusOf($report, 'host-binlog'));
        $this->assertSame('warn', $this->statusOf($report, 'host-certificate'));
        $this->assertStringContainsString('no successful full backup recorded', $this->messageOf($report, 'host-backup'));
    }

    public function test_a_missing_home_vat_rate_fails_the_preflight(): void
    {
        $this->app->make('db')->table('core_vat_rates')->delete();

        [$exit, $report] = $this->preflight();

        $this->assertSame(1, $exit);
        $this->assertSame('fail', $this->statusOf($report, 'reference-data'));
    }

    public function test_missing_reference_data_fails_the_preflight(): void
    {
        $this->app->make('db')->table('core_countries')->delete();

        [$exit, $report] = $this->preflight();

        $this->assertSame(1, $exit);
        $this->assertSame('fail', $this->statusOf($report, 'reference-data'));
        $this->assertStringContainsString('ft:reference:seed', $this->messageOf($report, 'reference-data'));
    }

    public function test_no_secret_value_reaches_the_output(): void
    {
        $secrets = [
            'app.key' => 'base64:'.base64_encode(str_repeat('K', 32)),
            'mail.mailers.smtp.username' => 'smtp-user-sentinel',
            'mail.mailers.smtp.password' => 'smtp-password-sentinel',
            'mail.default' => 'resend',
            'services.resend.key' => 're_resend-key-sentinel',
            'billing.payment_provider' => 'stripe',
            'billing.stripe.secret_key' => 'sk_test_stripe-key-sentinel',
            'billing.webhook_secrets' => ['webhook-secret-sentinel'],
            'billing.identity_key' => 'identity-key-sentinel-0123456789abcdef',
            'error-reporting.dsn' => 'https://dsn-public-key-sentinel@errors.example.org/1',
            'updates.signing_key' => 'signing-key-sentinel',
            'health.token' => 'health-token-sentinel',
            'services.nav.password' => 'nav-password-sentinel',
            'services.nav.signing_key' => 'nav-signing-sentinel',
        ];
        config($secrets);

        Artisan::call('ft:preflight');
        $text = Artisan::output();
        Artisan::call('ft:preflight', ['--json' => true]);
        $json = Artisan::output();

        foreach (['sentinel', str_repeat('K', 32), base64_encode(str_repeat('K', 32))] as $needle) {
            $this->assertStringNotContainsString($needle, $text.$json);
        }
    }

    public function test_the_json_report_has_a_stable_shape(): void
    {
        [, $report] = $this->preflight();

        $this->assertSame(['passed', 'counts', 'checks'], array_keys($report));
        $this->assertSame(['ok', 'warn', 'fail'], array_keys($report['counts']));
        $this->assertSame(['id', 'status', 'message'], array_keys($report['checks'][0]));
        $this->assertSame(array_sum($report['counts']), count($report['checks']));
    }

    public function test_the_channels_checks_are_part_of_the_report_and_pass_on_an_empty_platform(): void
    {
        [, $report] = $this->preflight();

        $channels = array_values(array_filter($report['checks'], static fn (array $check): bool => str_starts_with($check['id'], 'channels-')));

        $this->assertSame(['channels-connections', 'channels-auth', 'channels-degraded'], array_column($channels, 'id'));
        $this->assertSame(['ok'], array_values(array_unique(array_column($channels, 'status'))));
    }

    /**
     * @param  array<string, bool|string>  $options
     * @return array{int, array{passed: bool, counts: array<string, int>, checks: list<array{id: string, status: string, message: string}>}}
     */
    private function preflight(array $options = []): array
    {
        $exit = Artisan::call('ft:preflight', ['--json' => true, ...$options]);

        return [$exit, json_decode(Artisan::output(), true, 8, JSON_THROW_ON_ERROR)];
    }

    /**
     * @param  array{checks: list<array{id: string, status: string, message: string}>}  $report
     */
    private function statusOf(array $report, string $id): string
    {
        return $this->entry($report, $id)['status'];
    }

    /**
     * @param  array{checks: list<array{id: string, status: string, message: string}>}  $report
     */
    private function messageOf(array $report, string $id): string
    {
        return $this->entry($report, $id)['message'];
    }

    /**
     * @param  array{checks: list<array{id: string, status: string, message: string}>}  $report
     * @return array{id: string, status: string, message: string}
     */
    private function entry(array $report, string $id): array
    {
        foreach ($report['checks'] as $check) {
            if ($check['id'] === $id) {
                return $check;
            }
        }

        $this->fail("The preflight report has no check [{$id}].");
    }

    /**
     * @param  array{checks: list<array{id: string, status: string, message: string}>}  $report
     * @return array{id: string, status: string, message: string}|null
     */
    private function findCheck(array $report, string $id): ?array
    {
        foreach ($report['checks'] as $check) {
            if ($check['id'] === $id) {
                return $check;
            }
        }

        return null;
    }

    private function check(string $name, bool $passes): HealthCheck
    {
        return new readonly class($name, $passes) implements HealthCheck
        {
            public function __construct(private string $name, private bool $passes) {}

            public function name(): string
            {
                return $this->name;
            }

            public function check(): bool
            {
                return $this->passes;
            }
        };
    }

    private function configureHealthyProduction(): void
    {
        config([
            'app.env' => 'production',
            'invoicing.nav.software.id' => 'VENDOLUM-NAV-00001',
            'app.debug' => false,
            'app.url' => 'https://vendolum.com',
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'platform.admins' => ['owner@example.org'],
            'health.token' => 'health-token',
            'monitoring.version' => '2.0.0-alpha.1',
            'monitoring.status_dir' => $this->statusDirectory,
            'updates.signing_key' => 'signing-key',
            'error-reporting.dsn' => 'https://public@errors.example.org/1',
            'platform.support_email' => 'support@vendolum.example',
            'filesystems.default' => 's3',
            'queue.default' => 'redis',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.mail-provider.example.org',
            'mail.mailers.smtp.port' => 587,
            'mail.mailers.smtp.username' => 'smtp-user',
            'mail.mailers.smtp.password' => 'smtp-password',
            'mail.from.address' => 'noreply@vendolum.com',
            'legal.reviewed' => true,
            'legal.variables' => ['provider.legal_name' => 'Fountainbridge', 'customer.legal_name' => '[A Megrendelő teljes neve]'],
            'legal.variables_by_locale' => ['en' => ['provider.legal_name' => 'Fountainbridge', 'customer.legal_name' => '[Customer legal name]']],
            'billing.mode' => 'test',
            'billing.payment_provider' => 'fake',
            'billing.webhook_secrets' => [],
            'billing.identity_key' => str_repeat('i', 40),
            'services.nav.base_url' => 'https://api-test.onlineszamla.nav.gov.hu/invoiceService/v3',
            'receipt-data.production_enabled' => false,
        ]);

        $this->app->instance(ReadinessProbe::class, new ReadinessProbe([
            $this->check('database', true),
            $this->check('redis', true),
            $this->check('storage', true),
        ]));

        $this->app->instance(AppFilesProbe::class, new class implements AppFilesProbe
        {
            public function run(string $disk): ProbeOutcome
            {
                return new ProbeOutcome(null, Exposure::Private);
            }
        });
    }

    /**
     * @param  array<string, array{status: string, message: string}>|null  $checks
     */
    private function writeHostStatus(?array $checks = null, ?string $updatedAt = null): void
    {
        $healthy = array_fill_keys(['backup', 'binlog', 'certificate', 'agent', 'deploy'], ['status' => 'ok', 'message' => '']);

        file_put_contents($this->statusDirectory.'/monitor.json', json_encode([
            'schema' => 1,
            'updated_at' => $updatedAt ?? gmdate('Y-m-d\TH:i:s\Z'),
            'interval_seconds' => 60,
            'overall' => 'ok',
            'checks' => $checks ?? $healthy,
        ], JSON_THROW_ON_ERROR));
    }
}
