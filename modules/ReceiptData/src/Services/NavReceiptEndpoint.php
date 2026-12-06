<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

final readonly class NavReceiptEndpoint
{
    public const array ALLOWED_HOSTS = ['bv-receipt-if.enyugta.nav.gov.hu'];

    public static function url(string $path): string
    {
        $base = rtrim((string) config('receipt-data.sandbox_base_url'), '/');
        $parts = parse_url($base);

        if (! is_array($parts)
            || ($parts['scheme'] ?? null) !== 'https'
            || ! in_array(strtolower((string) ($parts['host'] ?? '')), self::ALLOWED_HOSTS, true)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['port'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            throw new NavEndpointNotAllowed('The NAV eNyugta endpoint is not an allowed sandbox endpoint.');
        }

        return $base.'/'.ltrim($path, '/');
    }
}
