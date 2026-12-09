<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

final readonly class WebhookSignature
{
    public const string HEADER = 'x-billing-signature';

    public function __construct(private int $toleranceSeconds = 300) {}

    /**
     * @param  list<string>  $secrets
     */
    public function verify(string $rawBody, ?string $header, array $secrets, int $now): bool
    {
        if ($header === null || $header === '' || $secrets === []) {
            return false;
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === [] || abs($now - $timestamp) > $this->toleranceSeconds) {
            return false;
        }

        foreach ($secrets as $secret) {
            if ($secret === '') {
                continue;
            }

            $expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);

            foreach ($signatures as $signature) {
                if (hash_equals($expected, $signature)) {
                    return true;
                }
            }
        }

        return false;
    }

    public function sign(string $rawBody, string $secret, int $timestamp): string
    {
        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);
    }
}
