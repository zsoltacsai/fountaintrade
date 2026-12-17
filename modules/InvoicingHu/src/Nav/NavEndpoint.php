<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

use FountainTrade\Invoicing\Contracts\NavEnvironment;

final readonly class NavEndpoint
{
    public const string TEST_HOST = 'api-test.onlineszamla.nav.gov.hu';

    public const string PRODUCTION_HOST = 'api.onlineszamla.nav.gov.hu';

    public const string BASE_PATH = '/invoiceService/v3';

    private const array OPERATIONS = ['tokenExchange', 'queryTaxpayer', 'manageInvoice', 'queryTransactionStatus', 'queryTransactionList', 'queryInvoiceCheck', 'queryInvoiceDigest', 'queryInvoiceData'];

    private function __construct(public NavEnvironment $environment) {}

    public static function for(NavEnvironment $environment): self
    {
        if ($environment === NavEnvironment::Production && config('invoicing-hu.nav.production_enabled') !== true) {
            throw NavEndpointRefused::because(NavEndpointRefused::PRODUCTION_DISABLED);
        }

        return new self($environment);
    }

    public function host(): string
    {
        return match ($this->environment) {
            NavEnvironment::Test => self::TEST_HOST,
            NavEnvironment::Production => self::PRODUCTION_HOST,
        };
    }

    public function url(string $operation): string
    {
        if (! in_array($operation, self::OPERATIONS, true)) {
            throw NavEndpointRefused::because(NavEndpointRefused::HOST_NOT_ALLOWED);
        }

        $url = 'https://'.$this->host().self::BASE_PATH.'/'.$operation;
        $this->assertAllowed($url);

        return $url;
    }

    public function assertAllowed(string $url): void
    {
        $parts = parse_url($url);

        if (
            $parts === false
            || ($parts['scheme'] ?? '') !== 'https'
            || strtolower($parts['host'] ?? '') !== $this->host()
            || isset($parts['port'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || ! str_starts_with($parts['path'] ?? '', self::BASE_PATH.'/')
        ) {
            throw NavEndpointRefused::because(NavEndpointRefused::HOST_NOT_ALLOWED);
        }
    }
}
