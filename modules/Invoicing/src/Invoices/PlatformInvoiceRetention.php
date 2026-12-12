<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class PlatformInvoiceRetention
{
    public const string INVALID_TENANT = 'invalid_platform_tenant_id';

    public const string INVALID_YEARS = 'invalid_retention_years';

    private const int MAX_YEARS = 100;

    public function __construct(private ConfigRepository $config) {}

    public function problem(): ?string
    {
        $tenantId = $this->config->get('invoicing.retention.platform_tenant_id');

        if ($tenantId !== null && self::positiveInt($tenantId, PHP_INT_MAX) === null) {
            return self::INVALID_TENANT;
        }

        return self::positiveInt($this->config->get('invoicing.retention.platform_years'), self::MAX_YEARS) === null ? self::INVALID_YEARS : null;
    }

    public function platformTenantId(): ?int
    {
        $this->assertValid();

        $tenantId = $this->config->get('invoicing.retention.platform_tenant_id');

        return $tenantId === null ? null : self::positiveInt($tenantId, PHP_INT_MAX);
    }

    public function isPlatformTenant(int $tenantId): bool
    {
        $configured = $this->config->get('invoicing.retention.platform_tenant_id');

        if ($configured === null) {
            return false;
        }

        $parsed = self::positiveInt($configured, PHP_INT_MAX);

        if ($parsed !== null) {
            return $parsed === $tenantId;
        }

        if (is_numeric($configured) && (int) $configured === $tenantId) {
            throw new InvalidPlatformRetention(self::INVALID_TENANT);
        }

        return false;
    }

    public function appliesTo(int $tenantId): bool
    {
        return $this->platformTenantId() === $tenantId;
    }

    public function years(): int
    {
        $this->assertValid();

        return (int) self::positiveInt($this->config->get('invoicing.retention.platform_years'), self::MAX_YEARS);
    }

    public function expiredBefore(CarbonImmutable $now): CarbonImmutable
    {
        return $now->subYears($this->years())->startOfDay();
    }

    private function assertValid(): void
    {
        $problem = $this->problem();

        if ($problem !== null) {
            throw new InvalidPlatformRetention($problem);
        }
    }

    private static function positiveInt(mixed $value, int $max): ?int
    {
        if (is_string($value) && preg_match('/^[1-9][0-9]{0,17}$/', trim($value)) === 1) {
            $value = (int) trim($value);
        }

        return is_int($value) && $value > 0 && $value <= $max ? $value : null;
    }
}
