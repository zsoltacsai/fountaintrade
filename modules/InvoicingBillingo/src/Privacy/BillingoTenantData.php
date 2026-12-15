<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Privacy;

use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use Illuminate\Database\DatabaseManager;

final readonly class BillingoTenantData implements TenantDataEraser
{
    public const array ERASED_TABLES = [
        'invoicing_billingo_settings',
        'invoicing_billingo_partner_mappings',
        'invoicing_billingo_vat_mappings',
    ];

    public const array RETAINED_TABLES = [];

    public function __construct(private DatabaseManager $database) {}

    public function priority(): int
    {
        return 51;
    }

    public function eraseTenant(int $tenantId): ErasureOutcome
    {
        $deleted = 0;

        foreach (self::ERASED_TABLES as $table) {
            $deleted += $this->database->table($table)->where('tenant_id', $tenantId)->delete();
        }

        return new ErasureOutcome('invoicing-billingo', deleted: $deleted);
    }
}
