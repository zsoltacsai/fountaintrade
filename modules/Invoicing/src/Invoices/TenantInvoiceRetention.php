<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class TenantInvoiceRetention
{
    public const string INVALID_WINDOW = 'invalid_tenant_export_days';

    private const int MAX_DAYS = 3650;

    public function __construct(private ConfigRepository $config) {}

    public function problem(): ?string
    {
        return $this->parsed() === null ? self::INVALID_WINDOW : null;
    }

    public function exportWindowDays(): int
    {
        return $this->parsed() ?? throw new InvalidTenantExportWindow;
    }

    private function parsed(): ?int
    {
        $value = $this->config->get('invoicing.retention.tenant_export_days');

        if (is_string($value) && preg_match('/^[1-9][0-9]{0,4}$/', trim($value)) === 1) {
            $value = (int) trim($value);
        }

        return is_int($value) && $value > 0 && $value <= self::MAX_DAYS ? $value : null;
    }
}
