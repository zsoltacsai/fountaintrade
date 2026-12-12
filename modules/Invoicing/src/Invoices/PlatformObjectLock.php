<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class PlatformObjectLock
{
    public const string INVALID_SWITCH = 'invalid_object_lock_switch';

    public const string INVALID_MODE = 'invalid_object_lock_mode';

    public const string WITHOUT_PLATFORM_TENANT = 'object_lock_without_platform_tenant';

    public const array MODES = ['COMPLIANCE', 'GOVERNANCE'];

    public function __construct(
        private ConfigRepository $config,
        private PlatformInvoiceRetention $retention,
    ) {}

    public function enabled(): bool
    {
        return $this->config->get('invoicing.retention.object_lock.enabled') === true;
    }

    public function problem(): ?string
    {
        $enabled = $this->config->get('invoicing.retention.object_lock.enabled');

        if (! is_bool($enabled)) {
            return self::INVALID_SWITCH;
        }

        if (! $enabled) {
            return null;
        }

        if (! in_array($this->config->get('invoicing.retention.object_lock.mode'), self::MODES, true)) {
            return self::INVALID_MODE;
        }

        return $this->retention->problem() === null && $this->retention->platformTenantId() !== null ? null : self::WITHOUT_PLATFORM_TENANT;
    }

    public function mode(): string
    {
        $this->assertValid();

        return (string) $this->config->get('invoicing.retention.object_lock.mode');
    }

    public function retainUntil(string $invoiceDate): CarbonImmutable
    {
        $this->assertValid();

        return CarbonImmutable::parse($invoiceDate, 'UTC')->startOfDay()->addYears($this->retention->years())->addDays(2);
    }

    public function assertValid(): void
    {
        $problem = $this->problem();

        if ($problem !== null) {
            throw new InvalidPlatformRetention($problem);
        }
    }
}
