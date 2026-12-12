<?php

declare(strict_types=1);

namespace App\Preflight\Sections;

use App\Exceptions\SupportAddress;
use App\Preflight\CheckResult;
use App\Preflight\CheckStatus;
use App\Preflight\PreflightSection;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Encryption\Encrypter;

final readonly class ApplicationSection implements PreflightSection
{
    private const array LOCAL_HOST_SUFFIXES = ['.test', '.example', '.localhost', '.local', '.invalid'];

    public function __construct(private Repository $config) {}

    public function name(): string
    {
        return 'application';
    }

    public function results(): array
    {
        return [
            CheckResult::when($this->config->get('app.env') === 'production', 'app-env', 'APP_ENV is production.', 'APP_ENV must be production.'),
            CheckResult::when($this->config->get('app.debug') === false, 'app-debug', 'APP_DEBUG is off.', 'APP_DEBUG must be false.'),
            $this->url(),
            $this->key(),
            $this->platformAdmins(),
            CheckResult::when(
                $this->filled('health.token'),
                'health-token',
                'HEALTH_TOKEN is set.',
                'HEALTH_TOKEN is empty: the health endpoints rely on the internal network restriction only.',
                CheckStatus::Warn,
            ),
            CheckResult::when(
                $this->filled('monitoring.version') && $this->config->get('monitoring.version') !== 'dev',
                'release-version',
                'FT_VERSION is set.',
                'FT_VERSION is empty or dev: the running release is not identifiable in monitoring and error reports.',
                CheckStatus::Warn,
            ),
            CheckResult::when(
                $this->filled('updates.signing_key'),
                'update-signing-key',
                'UPDATE_REQUEST_SIGNING_KEY is set.',
                'UPDATE_REQUEST_SIGNING_KEY is empty: one-click updates in /admin/updates are off (ft-deploy on the host still works).',
                CheckStatus::Warn,
            ),
            CheckResult::when(
                $this->filled('error-reporting.dsn'),
                'error-reporting',
                'ERROR_REPORTING_DSN is set.',
                'ERROR_REPORTING_DSN is empty: error reporting is off (log and error reference only); this needs a conscious owner decision.',
                CheckStatus::Warn,
            ),
            $this->supportContact(),
        ];
    }

    private function filled(string $key): bool
    {
        $value = $this->config->get($key);

        return is_string($value) && trim($value) !== '';
    }

    private function supportContact(): CheckResult
    {
        return CheckResult::when(
            SupportAddress::valid($this->config->get('platform.support_email')) !== null,
            'support-contact',
            'SUPPORT_EMAIL is set: the server error page shows the support address.',
            'SUPPORT_EMAIL is empty or not one plain e-mail address (letters, digits and . _ + - only): the server error page shows no support address; the support address is an owner decision.',
            CheckStatus::Warn,
        );
    }

    private function url(): CheckResult
    {
        $url = $this->config->get('app.url');
        $parts = is_string($url) ? parse_url($url) : false;
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        $https = is_array($parts) && strtolower((string) ($parts['scheme'] ?? '')) === 'https';

        if (! $https || $host === '') {
            return CheckResult::fail('app-url', 'APP_URL must be an https URL.');
        }

        if ($host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) !== false || $this->hasLocalSuffix($host)) {
            return CheckResult::fail('app-url', 'APP_URL must be the public host name, not localhost, an IP address or a reserved test domain.');
        }

        return CheckResult::ok('app-url', 'APP_URL is a public https URL.');
    }

    private function hasLocalSuffix(string $host): bool
    {
        foreach (self::LOCAL_HOST_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        return false;
    }

    private function key(): CheckResult
    {
        $key = $this->config->get('app.key');

        if (! is_string($key) || $key === '') {
            return CheckResult::fail('app-key', 'APP_KEY is not set.');
        }

        $raw = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;

        return CheckResult::when(
            is_string($raw) && Encrypter::supported($raw, (string) $this->config->get('app.cipher')),
            'app-key',
            'APP_KEY is a valid key for the configured cipher.',
            'APP_KEY is not a valid key for the configured cipher (generate one with key:generate and keep its offline copy).',
        );
    }

    private function platformAdmins(): CheckResult
    {
        $admins = $this->config->get('platform.admins');
        $admins = is_array($admins) ? $admins : [];

        if ($admins === []) {
            return CheckResult::fail('platform-admins', 'PLATFORM_ADMINS is empty: nobody can use /admin.');
        }

        foreach ($admins as $email) {
            if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                return CheckResult::warn('platform-admins', 'PLATFORM_ADMINS contains an entry that is not a valid e-mail address.');
            }
        }

        return CheckResult::ok('platform-admins', count($admins).' platform administrator(s) configured.');
    }
}
