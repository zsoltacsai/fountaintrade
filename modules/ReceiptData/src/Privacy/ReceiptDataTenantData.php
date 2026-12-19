<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Privacy;

use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use Illuminate\Database\DatabaseManager;

final readonly class ReceiptDataTenantData implements TenantDataEraser
{
    public const string RETENTION_BASIS = 'accounting_records';

    public const array ERASED_TABLES = [
        'receipt_data_production_credentials',
        'receipt_data_production_approvals',
        'receipt_data_nav_vat_category_mappings',
        'receipt_data_deadline_alerts',
    ];

    public const array RETAINED_TABLES = [
        'receipt_data_submissions',
    ];

    public function __construct(private DatabaseManager $database) {}

    public function priority(): int
    {
        return 60;
    }

    public function eraseTenant(int $tenantId): ErasureOutcome
    {
        $deleted = 0;

        foreach (self::ERASED_TABLES as $table) {
            $deleted += $this->database->table($table)->where('tenant_id', $tenantId)->delete();
        }

        $anonymized = $this->database->table('receipt_data_submissions')
            ->where('tenant_id', $tenantId)
            ->whereNotNull('requested_by')
            ->update(['requested_by' => null]);

        $retained = $this->database->table('receipt_data_submissions')->where('tenant_id', $tenantId)->count();

        return new ErasureOutcome(
            'receipt-data',
            anonymized: $anonymized,
            deleted: $deleted,
            retained: $retained,
            retentionBasis: $retained > 0 ? self::RETENTION_BASIS : null,
        );
    }
}
