<?php

declare(strict_types=1);

namespace App\Preflight\Sections;

use App\Preflight\CheckResult;
use App\Preflight\PreflightSection;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Invoicing\Contracts\NavSoftwareIdentifier;
use Illuminate\Contracts\Config\Repository;

final readonly class InvoicingOperationsSection implements PreflightSection
{
    private const string NAV_PRODUCTION_FLAG = 'invoicing-hu.nav-production';

    private const string DELIVERY_FLAG = 'invoicing.delivery-email';

    private const string WEBHOOK_SECRET_PREFIX = 'whsec_';

    public function __construct(private Repository $config, private FeatureFlags $flags) {}

    public function name(): string
    {
        return 'invoicing-operations';
    }

    public function results(): array
    {
        return [
            $this->productionConsistency(),
            $this->navLimits(),
            $this->navPayloadDisk(),
            $this->deliveryWebhook(),
            $this->pdfAlert(),
        ];
    }

    private function productionConsistency(): CheckResult
    {
        $id = 'invoicing-nav-production-consistency';
        $switch = $this->config->get('invoicing-hu.nav.production_enabled') === true;
        $flag = $this->platformFlag(self::NAV_PRODUCTION_FLAG);
        $software = $this->config->get('invoicing.nav.software.id');
        $softwareReady = NavSoftwareIdentifier::isWellFormed($software) && ! NavSoftwareIdentifier::isPlaceholder($software);

        if (! $switch && ! $flag) {
            return CheckResult::ok($id, 'The NAV production reporting is closed: the platform switch and the platform flag are both off.');
        }

        if ($switch && ! $softwareReady) {
            return CheckResult::fail($id, 'The NAV production switch is ON but NAV_SOFTWARE_ID is malformed or still the placeholder: every production call is refused.');
        }

        if ($switch && $flag) {
            return CheckResult::warn($id, 'The NAV production reporting is open: the platform switch and the platform flag are both on; it needs the written owner approval per tenant (TD31).');
        }

        return $switch
            ? CheckResult::warn($id, 'The NAV production switch is ON but the platform flag is off: only tenants with their own flag report to production; this needs the owner approval per tenant (TD31).')
            : CheckResult::warn($id, 'The NAV production platform flag is on but the platform switch is off: the flag has no effect, the reporting stays on the NAV test host.');
    }

    private function navLimits(): CheckResult
    {
        $id = 'invoicing-nav-limits';
        $values = [
            'invoicing-hu.nav.requests_per_second' => 100,
            'invoicing-hu.nav.breaker.threshold' => 100,
            'invoicing-hu.nav.breaker.window_seconds' => 3600,
            'invoicing-hu.nav.breaker.probe_seconds' => 3600,
            'invoicing-hu.incoming.window_days' => 35,
        ];
        $invalid = [];

        foreach ($values as $key => $maximum) {
            if (! $this->positiveInt($this->config->get($key), $maximum)) {
                $invalid[] = $key;
            }
        }

        if ($invalid !== []) {
            return CheckResult::fail($id, 'These NAV limit settings are not whole numbers in their allowed range: '.implode(', ', $invalid).'.');
        }

        if ((int) $this->config->get('invoicing-hu.nav.breaker.threshold') > 10 || (int) $this->config->get('invoicing-hu.nav.breaker.probe_seconds') > 300) {
            return CheckResult::warn($id, 'The NAV outage breaker reacts slowly (threshold above 10 failures or probe interval above 300 seconds): the 24 hour deadline clock starts late.');
        }

        return CheckResult::ok($id, 'The NAV request rate, outage breaker and incoming window settings are valid.');
    }

    private function navPayloadDisk(): CheckResult
    {
        $id = 'invoicing-nav-payload-disk';
        $disks = array_unique([(string) $this->config->get('invoicing-hu.nav.payload_disk'), (string) $this->config->get('invoicing-hu.incoming.disk')]);
        $local = array_values(array_filter($disks, fn (string $disk): bool => $this->config->get('filesystems.disks.'.$disk.'.driver') !== 's3'));

        if ($local === []) {
            return CheckResult::ok($id, 'The NAV request and incoming invoice payloads are stored on an S3 compatible disk.');
        }

        $message = 'The disk of the stored NAV payloads ('.implode(', ', $local).') is not an S3 compatible disk: the payloads would be lost with the image.';

        return $this->config->get('app.env') === 'production' ? CheckResult::fail($id, $message) : CheckResult::warn($id, $message);
    }

    private function deliveryWebhook(): CheckResult
    {
        $id = 'invoicing-delivery-webhook';

        if (! $this->platformFlag(self::DELIVERY_FLAG)) {
            return CheckResult::ok($id, 'The invoice e-mail delivery is not on at platform scope: no delivery webhook is required here.');
        }

        if ($this->config->get('mail.default') !== 'resend') {
            return CheckResult::warn($id, 'The invoice e-mail delivery is on but the mailer is not Resend: delivery status and bounces are not tracked.');
        }

        $secret = trim((string) $this->config->get('services.resend.webhook_secret'));

        if ($secret === '') {
            return CheckResult::fail($id, 'The invoice e-mail delivery is on but RESEND_WEBHOOK_SECRET is empty: bounces and complaints never reach the delivery log.');
        }

        return str_starts_with($secret, self::WEBHOOK_SECRET_PREFIX)
            ? CheckResult::ok($id, 'The invoice e-mail delivery is on and the Resend webhook secret is set.')
            : CheckResult::warn($id, 'The invoice e-mail delivery is on but RESEND_WEBHOOK_SECRET does not start with whsec_: check that it is the signing secret of the webhook.');
    }

    private function pdfAlert(): CheckResult
    {
        $id = 'invoicing-own-pdf-alert';
        $alert = $this->config->get('invoicing-own.pdf.pending_alert_minutes');
        $minimum = $this->config->get('invoicing-own.pdf.pending_min_age_seconds');

        if (! $this->positiveInt($alert, 1440) || ! $this->positiveInt($minimum, 3600)) {
            return CheckResult::fail($id, 'invoicing-own.pdf.pending_alert_minutes or pending_min_age_seconds is not a whole number in its allowed range: the stale PDF alert does not work.');
        }

        if ((int) $alert > 60 || (int) $minimum >= (int) $alert * 60) {
            return CheckResult::warn($id, 'The pending PDF alert is too lax (over 60 minutes, or not above the minimum age before the completion): a missing PDF stays unnoticed.');
        }

        return CheckResult::ok($id, 'The pending PDF alert threshold and the minimum age before the completion are valid.');
    }

    private function platformFlag(string $flag): bool
    {
        return $this->flags->defined($flag) && $this->flags->active($flag, FeatureContext::platform());
    }

    private function positiveInt(mixed $value, int $maximum): bool
    {
        return is_int($value) && $value >= 1 && $value <= $maximum;
    }
}
