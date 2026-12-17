<?php

declare(strict_types=1);

namespace App\Preflight\Sections;

use App\Preflight\CheckResult;
use App\Preflight\CheckStatus;
use App\Preflight\PreflightSection;
use Illuminate\Contracts\Config\Repository;

final readonly class MailSection implements PreflightSection
{
    private const array NON_DELIVERING_MAILERS = ['log', 'array', 'null'];

    private const array LOCAL_SMTP_HOSTS = ['127.0.0.1', '::1', 'localhost', 'mailpit', 'mailhog'];

    private const array RESERVED_DOMAIN_SUFFIXES = ['.test', '.example', '.localhost', '.local', '.invalid'];

    private const string RESEND_KEY_PREFIX = 're_';

    private const string RESEND_WEBHOOK_SECRET_PREFIX = 'whsec_';

    public function __construct(private Repository $config) {}

    public function name(): string
    {
        return 'mail';
    }

    public function results(): array
    {
        $mailer = $this->config->get('mail.default');
        $results = [CheckResult::when(
            is_string($mailer) && ! in_array($mailer, self::NON_DELIVERING_MAILERS, true),
            'mail-mailer',
            'MAIL_MAILER delivers messages.',
            'MAIL_MAILER does not deliver (log, array or null): registration, invitations and password resets send no mail.',
        )];

        if ($mailer === 'smtp') {
            array_push($results, ...$this->smtp());
        }

        if ($mailer === 'resend') {
            array_push($results, ...$this->resend());
        }

        $results[] = $this->from();

        return $results;
    }

    /**
     * @return list<CheckResult>
     */
    private function resend(): array
    {
        $key = trim((string) $this->config->get('services.resend.key'));
        $baseUrl = strtolower(trim((string) $this->config->get('services.resend.base_url')));
        $domain = $this->fromDomain();

        $results = [CheckResult::when($key !== '', 'mail-resend-key', 'RESEND_API_KEY is set.', 'RESEND_API_KEY is empty: no message can be sent through Resend.')];

        if ($key !== '') {
            $results[] = CheckResult::when(
                str_starts_with($key, self::RESEND_KEY_PREFIX),
                'mail-resend-key-format',
                'RESEND_API_KEY starts with "'.self::RESEND_KEY_PREFIX.'", as Resend API keys do.',
                'RESEND_API_KEY does not start with "'.self::RESEND_KEY_PREFIX.'": check that it is a Resend API key.',
                CheckStatus::Warn,
            );
        }

        $results[] = CheckResult::when(str_starts_with($baseUrl, 'https://'), 'mail-resend-endpoint', 'RESEND_BASE_URL is an https URL.', 'RESEND_BASE_URL must be an https URL.');
        $results[] = CheckResult::when(
            $domain !== '' && ! $this->isSharedResendDomain($domain),
            'mail-resend-from-domain',
            'MAIL_FROM_ADDRESS uses an own sender domain.',
            'MAIL_FROM_ADDRESS has no sender domain or uses the shared resend.dev test domain, which delivers only to the Resend account owner: verify your own domain in Resend.',
        );

        $secret = trim((string) $this->config->get('services.resend.webhook_secret'));
        $results[] = CheckResult::when(
            str_starts_with($secret, self::RESEND_WEBHOOK_SECRET_PREFIX),
            'mail-resend-webhook-secret',
            'RESEND_WEBHOOK_SECRET is set.',
            'RESEND_WEBHOOK_SECRET is empty or does not start with "'.self::RESEND_WEBHOOK_SECRET_PREFIX.'": the delivery status of tracked mail cannot be received.',
            CheckStatus::Warn,
        );

        return $results;
    }

    private function isPlaceholderDomain(string $domain): bool
    {
        return preg_match('/(^|\.)example\.[a-z]+(\.[a-z]+)*$/', $domain) === 1;
    }

    private function isSharedResendDomain(string $domain): bool
    {
        return $domain === 'resend.dev' || str_ends_with($domain, '.resend.dev');
    }

    private function fromDomain(): string
    {
        $address = strtolower(trim((string) $this->config->get('mail.from.address')));

        return filter_var($address, FILTER_VALIDATE_EMAIL) === false ? '' : substr($address, (int) strrpos($address, '@') + 1);
    }

    /**
     * @return list<CheckResult>
     */
    private function smtp(): array
    {
        $host = strtolower(trim((string) $this->config->get('mail.mailers.smtp.host')));
        $port = (int) $this->config->get('mail.mailers.smtp.port');
        $hasCredentials = trim((string) $this->config->get('mail.mailers.smtp.username')) !== ''
            && trim((string) $this->config->get('mail.mailers.smtp.password')) !== '';

        return [
            CheckResult::when(
                $host !== '' && ! in_array($host, self::LOCAL_SMTP_HOSTS, true),
                'mail-smtp-host',
                'MAIL_HOST points to a remote SMTP server.',
                'MAIL_HOST is empty or a local development server.',
            ),
            CheckResult::when($port > 0 && $port <= 65535, 'mail-smtp-port', 'MAIL_PORT is valid.', 'MAIL_PORT is not a valid port.'),
            CheckResult::when(
                $hasCredentials,
                'mail-smtp-credentials',
                'MAIL_USERNAME and MAIL_PASSWORD are set.',
                'MAIL_USERNAME or MAIL_PASSWORD is empty: confirm the SMTP server accepts unauthenticated mail.',
                CheckStatus::Warn,
            ),
        ];
    }

    private function from(): CheckResult
    {
        $address = strtolower(trim((string) $this->config->get('mail.from.address')));
        $valid = filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
        $domain = $valid ? substr($address, (int) strrpos($address, '@') + 1) : '';

        if ($this->isPlaceholderDomain($domain)) {
            return CheckResult::fail('mail-from', 'MAIL_FROM_ADDRESS uses a placeholder domain (example.*), such as the framework default hello@example.com.');
        }

        foreach (self::RESERVED_DOMAIN_SUFFIXES as $suffix) {
            if (str_ends_with('.'.$domain, $suffix)) {
                return CheckResult::fail('mail-from', 'MAIL_FROM_ADDRESS uses a reserved test domain.');
            }
        }

        return CheckResult::when($valid, 'mail-from', 'MAIL_FROM_ADDRESS is a valid address.', 'MAIL_FROM_ADDRESS is empty or not a valid e-mail address.');
    }
}
