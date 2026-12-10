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

        $results[] = $this->from();

        return $results;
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

        foreach (self::RESERVED_DOMAIN_SUFFIXES as $suffix) {
            if (str_ends_with('.'.$domain, $suffix)) {
                return CheckResult::fail('mail-from', 'MAIL_FROM_ADDRESS uses a reserved test domain.');
            }
        }

        return CheckResult::when($valid, 'mail-from', 'MAIL_FROM_ADDRESS is a valid address.', 'MAIL_FROM_ADDRESS is empty or not a valid e-mail address.');
    }
}
