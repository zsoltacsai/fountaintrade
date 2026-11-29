<?php

declare(strict_types=1);

namespace FountainTrade\Core\Audit;

use Illuminate\Support\Str;

final class AuditContextSanitizer
{
    public const string REDACTED = '[REDACTED]';

    public const string UNSUPPORTED = '[UNSUPPORTED]';

    /**
     * @var list<string>
     */
    private const array SENSITIVE_KEYS = [
        'access_key',
        'api_key',
        'apikey',
        'authorization',
        'bank_account',
        'client_secret',
        'cookie',
        'credentials',
        'csrf_token',
        'current_password',
        'eu_vat_number',
        'iban',
        'password',
        'password_confirmation',
        'pin',
        'private_key',
        'recovery_codes',
        'remember_token',
        'secret',
        'session',
        'signature',
        'signing_key',
        'tax_id',
        'tax_number',
        'token',
        'xsrf_token',
    ];

    /**
     * @var list<string>
     */
    private const array SENSITIVE_SUFFIXES = [
        '_access_key',
        '_api_key',
        '_apikey',
        '_bank_account',
        '_credentials',
        '_iban',
        '_password',
        '_pin',
        '_private_key',
        '_recovery_codes',
        '_secret',
        '_signature',
        '_signing_key',
        '_tax_id',
        '_tax_number',
        '_token',
    ];

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function sanitize(array $context): array
    {
        $clean = [];

        foreach ($context as $key => $value) {
            $clean[$key] = $this->isSensitive((string) $key) ? self::REDACTED : $this->sanitizeValue($value);
        }

        return $clean;
    }

    private function isSensitive(string $key): bool
    {
        $normalized = strtolower(str_replace('-', '_', $key));

        if (in_array($normalized, self::SENSITIVE_KEYS, true)) {
            return true;
        }

        return Str::endsWith($normalized, self::SENSITIVE_SUFFIXES);
    }

    private function sanitizeValue(mixed $value): mixed
    {
        if (is_array($value)) {
            /** @var array<string, mixed> $value */
            return $this->sanitize($value);
        }

        if ($value === null || is_scalar($value)) {
            return $value;
        }

        return self::UNSUPPORTED;
    }
}
