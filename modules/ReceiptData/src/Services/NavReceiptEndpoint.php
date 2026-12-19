<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;

final readonly class NavReceiptEndpoint
{
    public const string SANDBOX_HOST = 'bv-receipt-if.enyugta.nav.gov.hu';

    public const string PRODUCTION_HOST = 'receipt-if.enyugta.nav.gov.hu';

    public const array ALLOWED_HOSTS = [self::SANDBOX_HOST, self::PRODUCTION_HOST];

    public const string PRODUCTION_FEATURE = 'receipt-data.enyugta-production';

    public static function environment(): NavEnvironment
    {
        return self::productionAllowed() ? NavEnvironment::Production : NavEnvironment::Sandbox;
    }

    public static function productionAllowed(): bool
    {
        return self::verificationAllowed()
            && app(FeatureFlags::class)->active(self::PRODUCTION_FEATURE, new FeatureContext(app(TenantContext::class)->currentTenantId()));
    }

    public static function verificationAllowed(): bool
    {
        return config('receipt-data.production_enabled') === true
            && app(ReceiptProductionApprovalLookup::class)->approvedForCurrentTenant();
    }

    public static function url(string $path, NavEnvironment $environment = NavEnvironment::Sandbox, bool $verification = false): string
    {
        if ($environment === NavEnvironment::Production) {
            $allowed = $verification
                ? $path === 'auth/token' && self::verificationAllowed()
                : self::productionAllowed();

            if (! $allowed) {
                throw new NavEndpointNotAllowed('The NAV eNyugta production endpoint is disabled.');
            }
        }

        [$configKey, $expectedHost] = $environment === NavEnvironment::Production
            ? ['receipt-data.production_base_url', self::PRODUCTION_HOST]
            : ['receipt-data.sandbox_base_url', self::SANDBOX_HOST];
        $base = rtrim((string) config($configKey), '/');
        $parts = parse_url($base);

        if (! is_array($parts)
            || ($parts['scheme'] ?? null) !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== $expectedHost
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['port'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            throw new NavEndpointNotAllowed(sprintf('The NAV eNyugta endpoint is not an allowed %s endpoint.', $environment->value));
        }

        return $base.'/'.ltrim($path, '/');
    }
}
