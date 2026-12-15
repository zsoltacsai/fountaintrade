<?php

declare(strict_types=1);

namespace App\Preflight\Sections;

use App\Preflight\CheckResult;
use App\Preflight\CheckStatus;
use App\Preflight\PreflightSection;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Invoicing\Contracts\NavSoftwareIdentifier;
use Illuminate\Contracts\Config\Repository;

final readonly class IntegrationSection implements PreflightSection
{
    private const string NAV_TEST_MARKER = 'api-test';

    private const string NAV_PRODUCTION_FLAG = 'receipt-data.enyugta-production';

    private const string BILLINGO_HOST = 'api.billingo.hu';

    public function __construct(private Repository $config, private FeatureFlags $flags) {}

    public function name(): string
    {
        return 'integrations';
    }

    public function results(): array
    {
        $enabled = $this->flags->enabled(FeatureContext::platform());
        $navProduction = $this->flags->defined(self::NAV_PRODUCTION_FLAG) && $this->flags->active(self::NAV_PRODUCTION_FLAG, FeatureContext::platform());

        return [
            CheckResult::ok('platform-flags', $enabled === [] ? 'No feature flag is on at platform scope.' : 'Flags on at platform scope: '.implode(', ', $enabled).'.'),
            CheckResult::when(
                str_contains((string) $this->config->get('services.nav.base_url'), self::NAV_TEST_MARKER),
                'nav-invoice-endpoint',
                'The platform NAV Online Invoice endpoint is the NAV test system.',
                'NAV_BASE_URL does not point to the NAV test system: the pilot runs sandbox only.',
                CheckStatus::Warn,
            ),
            ...$this->invoicingResults(),
            CheckResult::when(
                $this->config->get('receipt-data.production_enabled') !== true && ! $navProduction,
                'nav-receipt-production',
                'The NAV eNyugta production submission is closed.',
                'The NAV eNyugta production switch or platform flag is on: the pilot runs sandbox only; this needs the owner decision.',
                CheckStatus::Warn,
            ),
        ];
    }

    /**
     * @return list<CheckResult>
     */
    private function invoicingResults(): array
    {
        $issuing = $this->config->get('invoicing-billingo.issuance_enabled') === true;
        $baseUrl = (string) $this->config->get('invoicing-billingo.base_url');
        $endpointIsSecure = strtolower((string) parse_url($baseUrl, PHP_URL_SCHEME)) === 'https' && parse_url($baseUrl, PHP_URL_HOST) === self::BILLINGO_HOST;

        return [
            CheckResult::when(
                ! $issuing,
                'invoicing-billingo-issuance',
                'Billingo invoice issuance is closed: no provider is selectable and no live invoice is issued.',
                'Billingo invoice issuance is ON: the provider is selectable and verified tenants issue live invoices; the pilot starts without invoicing, so this needs the owner decision (go-live checklist).',
                CheckStatus::Warn,
            ),
            CheckResult::when(
                $this->config->get('invoicing-own.issuance_enabled') !== true,
                'invoicing-own-issuance',
                'Own invoicer issuance is closed: the own provider is not selectable and no invoice is issued by this system.',
                'Own invoicer issuance is ON: tenants with an activated own invoicer can select it; the pilot starts without invoicing, so this needs the owner decision (go-live checklist).',
                CheckStatus::Warn,
            ),
            CheckResult::when(
                $this->config->get('invoicing-own.issuance_enabled') !== true || $this->config->get('app.env') !== 'production' || $this->ownDeclarationsApproved(),
                'invoicing-own-declarations',
                'The own invoicer declaration wording is not required to be approved here (issuance closed or not production) or is approved.',
                'The own invoicer issuance is ON in production but the declaration wording version is a draft or not in INVOICING_OWN_APPROVED_DECLARATIONS_VERSIONS: activation and selection are refused until the legal review (D5) approves a version.',
            ),
            CheckResult::when(
                $this->config->get('invoicing-own.issuance_enabled') !== true || $this->config->get('app.env') !== 'production' || $this->config->get('invoicing-own.numbering_confirmed') === true,
                'invoicing-own-numbering',
                'The own invoicer numbering pattern does not need the accountant confirmation here (issuance closed or not production) or is confirmed.',
                'The own invoicer issuance is ON in production but the numbering pattern (TD9) is not confirmed by the accountant (INVOICING_OWN_NUMBERING_CONFIRMED): opening a series and issuing are refused.',
            ),
            CheckResult::when(
                $this->config->get('invoicing-own.issuance_enabled') !== true || $this->config->get('invoicing-own.pdf_download_hardened') === true,
                'invoicing-own-download-hardening',
                'The own invoicer PDF download hardening gate (OI4c) is not required here (issuance closed) or is open.',
                'The own invoicer issuance is ON but the PDF download hardening (OI4c: attachment disposition and download audit) is not done: the own provider stays unavailable for every tenant.',
            ),
            CheckResult::when(
                $this->config->get('invoicing-own.issuance_enabled') !== true || $this->ownPdfDirectoriesWritable(),
                'invoicing-own-pdf-directories',
                'The own invoicer PDF work directories are not needed here (issuance closed) or are writable by the application user.',
                'The own invoicer issuance is ON but the PDF work or chroot directory (invoicing-own.pdf.work_directory, invoicing-own.pdf.chroot) is not writable and cannot be created by the application user: no PDF can be rendered (the app-storage volume must be writable, the root file system may stay read-only).',
            ),
            CheckResult::when(
                ! $issuing || $endpointIsSecure,
                'invoicing-billingo-endpoint',
                $issuing ? 'The Billingo API endpoint is the https production host.' : 'The Billingo endpoint is not used while issuance is closed.',
                'Billingo issuance is on but the Billingo API base URL is not https://'.self::BILLINGO_HOST.': live invoices would go to an unexpected host.',
            ),
            CheckResult::when(
                $this->config->get('invoicing.development_issuer.enabled') !== true || in_array($this->config->get('app.env'), ['local', 'testing'], true),
                'invoicing-development-issuer',
                'The development invoice numbering is closed outside local and testing.',
                'The development invoice issuer is enabled outside local and testing: it numbers invoices that are not legal documents (it stays inert there, the setting must be removed).',
                CheckStatus::Warn,
            ),
            $this->navSoftwareIdResult(),
            CheckResult::when(
                is_string($this->config->get('invoicing.nav.software.dev_contact')) && filter_var($this->config->get('invoicing.nav.software.dev_contact'), FILTER_VALIDATE_EMAIL) !== false,
                'invoicing-nav-software-contact',
                'The NAV software contact address is a valid e-mail address.',
                'NAV_SOFTWARE_DEV_CONTACT is not a valid e-mail address: the NAV writes operational problems to it.',
            ),
            ...$this->platformRetentionResults($issuing),
            $this->objectLockResult($issuing),
        ];
    }

    private function ownDeclarationsApproved(): bool
    {
        $version = (string) $this->config->get('invoicing-own.declarations_version');

        return ! str_ends_with($version, '-draft')
            && in_array($version, (array) $this->config->get('invoicing-own.approved_declarations_versions', []), true);
    }

    private function navSoftwareIdResult(): CheckResult
    {
        $id = $this->config->get('invoicing.nav.software.id');

        if (! NavSoftwareIdentifier::isWellFormed($id)) {
            return CheckResult::fail('invoicing-nav-software-id', 'NAV_SOFTWARE_ID is not 18 characters of digits, upper case letters and hyphens: the NAV rejects the requests that carry it.');
        }

        if (NavSoftwareIdentifier::isPlaceholder($id)) {
            return $this->config->get('app.env') === 'production'
                ? CheckResult::fail('invoicing-nav-software-id', 'NAV_SOFTWARE_ID is still the placeholder value: set the software identifier the owner registered before the production run.')
                : CheckResult::warn('invoicing-nav-software-id', 'NAV_SOFTWARE_ID is still the placeholder value: the owner has to give the real software identifier before the NAV production run.');
        }

        return CheckResult::ok('invoicing-nav-software-id', 'The NAV software identifier has the 18 character form the NAV expects and is not the placeholder.');
    }

    /**
     * @return list<CheckResult>
     */
    private function platformRetentionResults(bool $issuing): array
    {
        $tenantId = $this->config->get('invoicing.retention.platform_tenant_id');
        $tenantGiven = $tenantId !== null;

        return [
            CheckResult::when(
                $this->positiveInt($this->config->get('invoicing.retention.platform_years'), 100),
                'invoicing-platform-retention-years',
                'INVOICING_PLATFORM_RETENTION_YEARS is a valid number of years: the platform invoice PDFs are deleted only after it.',
                'INVOICING_PLATFORM_RETENTION_YEARS is not a whole number of years between 1 and 100: the platform invoice PDF deletion and the buyer anonymization refuse to run.',
            ),
            CheckResult::when(
                $this->positiveInt($this->config->get('invoicing.retention.tenant_export_days'), 3650),
                'invoicing-tenant-export-window',
                'INVOICING_TENANT_EXPORT_DAYS is a valid number of days: the invoice PDFs of an erased workspace are deleted only after it.',
                'INVOICING_TENANT_EXPORT_DAYS is not a whole number of days between 1 and 3650: the deletion of the invoice PDFs of erased workspaces refuses to run.',
            ),
            CheckResult::when(
                ! $tenantGiven ? ! $issuing : $this->positiveInt($tenantId, PHP_INT_MAX),
                'invoicing-platform-tenant',
                $tenantGiven ? 'INVOICING_PLATFORM_TENANT_ID is a valid tenant id.' : 'INVOICING_PLATFORM_TENANT_ID is not set and invoice issuance is closed.',
                $tenantGiven
                    ? 'INVOICING_PLATFORM_TENANT_ID is not a positive whole number: the platform invoice PDF deletion and the buyer anonymization refuse to run.'
                    : 'Invoice issuance is on but INVOICING_PLATFORM_TENANT_ID is not set: the platform invoices would not get the extended retention.',
            ),
        ];
    }

    private function objectLockResult(bool $issuing): CheckResult
    {
        $enabled = $this->config->get('invoicing.retention.object_lock.enabled');
        $mode = $this->config->get('invoicing.retention.object_lock.mode');
        $tenantId = $this->config->get('invoicing.retention.platform_tenant_id');

        if (! is_bool($enabled)) {
            return CheckResult::fail('invoicing-object-lock', 'INVOICING_PLATFORM_OBJECT_LOCK_ENABLED is not true or false: platform invoice PDFs are not stored until it is fixed.');
        }

        if (! $enabled) {
            return $issuing
                ? CheckResult::warn('invoicing-object-lock', 'The platform invoice PDFs are stored without Object Lock (write-once): decide it with the S3 provider before issuing platform invoices.')
                : CheckResult::ok('invoicing-object-lock', 'The platform invoice Object Lock hook is off.');
        }

        if (! in_array($mode, ['COMPLIANCE', 'GOVERNANCE'], true)) {
            return CheckResult::fail('invoicing-object-lock', 'INVOICING_PLATFORM_OBJECT_LOCK_MODE is not COMPLIANCE or GOVERNANCE: platform invoice PDFs are not stored until it is fixed.');
        }

        return CheckResult::when(
            $tenantId !== null && $this->positiveInt($tenantId, PHP_INT_MAX),
            'invoicing-object-lock',
            'Object Lock is on for the platform invoice PDFs ('.$mode.'): the bucket must have been created with Object Lock enabled.',
            'Object Lock is on but INVOICING_PLATFORM_TENANT_ID is not set: the hook would protect nothing and platform invoice PDFs are not stored.',
        );
    }

    private function positiveInt(mixed $value, int $max): bool
    {
        if (is_string($value) && preg_match('/^[1-9][0-9]{0,17}$/', trim($value)) === 1) {
            $value = (int) trim($value);
        }

        return is_int($value) && $value > 0 && $value <= $max;
    }

    private function ownPdfDirectoriesWritable(): bool
    {
        foreach (['invoicing-own.pdf.work_directory', 'invoicing-own.pdf.chroot'] as $key) {
            $path = (string) $this->config->get($key);

            while ($path !== '' && ! is_dir($path) && dirname($path) !== $path) {
                $path = dirname($path);
            }

            if ($path === '' || ! is_dir($path) || ! is_writable($path)) {
                return false;
            }
        }

        return true;
    }
}
