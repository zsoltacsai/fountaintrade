<?php

declare(strict_types=1);

namespace App\Mail\Resend;

use SensitiveParameter;

final readonly class ResendWebhookVerifier
{
    private const string SECRET_PREFIX = 'whsec_';

    public function __construct(
        #[SensitiveParameter] private ?string $secret,
        private int $toleranceSeconds,
    ) {}

    public function configured(): bool
    {
        return $this->key() !== null;
    }

    /**
     * @throws InvalidWebhookSignature
     */
    public function verify(string $body, ?string $id, ?string $timestamp, ?string $signatures, int $now): void
    {
        $key = $this->key();

        if ($key === null) {
            throw InvalidWebhookSignature::because('not_configured');
        }

        if ($id === null || $id === '' || $timestamp === null || $signatures === null || $signatures === '') {
            throw InvalidWebhookSignature::because('missing_header');
        }

        if (preg_match('/^\d{1,12}$/', $timestamp) !== 1) {
            throw InvalidWebhookSignature::because('invalid_timestamp');
        }

        if (abs($now - (int) $timestamp) > $this->toleranceSeconds) {
            throw InvalidWebhookSignature::because('outside_window');
        }

        $expected = base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.$body, $key, true));

        foreach (explode(' ', $signatures) as $candidate) {
            [$version, $signature] = array_pad(explode(',', $candidate, 2), 2, '');

            if ($version === 'v1' && hash_equals($expected, $signature)) {
                return;
            }
        }

        throw InvalidWebhookSignature::because('mismatch');
    }

    private function key(): ?string
    {
        $secret = trim((string) $this->secret);

        if ($secret === '') {
            return null;
        }

        $decoded = base64_decode(str_starts_with($secret, self::SECRET_PREFIX) ? substr($secret, strlen(self::SECRET_PREFIX)) : $secret, true);

        return $decoded === false || $decoded === '' ? null : $decoded;
    }
}
