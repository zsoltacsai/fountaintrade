<?php

declare(strict_types=1);

namespace App\ErrorReporting;

final readonly class ErrorReportingDsn
{
    private function __construct(
        public string $publicKey,
        public string $envelopeUrl,
    ) {}

    public static function parse(?string $dsn): ?self
    {
        if ($dsn === null || trim($dsn) === '') {
            return null;
        }

        $parts = parse_url(trim($dsn));

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'], $parts['user'], $parts['path'])) {
            return null;
        }

        if (isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);

        if (! in_array($scheme, ['https', 'http'], true) || ($scheme === 'http' && ! self::isInternalHost($host))) {
            return null;
        }

        if (preg_match('#^(?<prefix>(?:/[A-Za-z0-9._-]+)*)/(?<project>[0-9]+)/?$#', $parts['path'], $path) !== 1) {
            return null;
        }

        if (preg_match('/^[A-Za-z0-9]+$/', $parts['user']) !== 1) {
            return null;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return new self(
            $parts['user'],
            sprintf('%s://%s%s%s/api/%s/envelope/', $scheme, $host, $port, $path['prefix'], $path['project']),
        );
    }

    private static function isInternalHost(string $host): bool
    {
        if ($host === 'localhost' || ! str_contains($host, '.')) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
}
