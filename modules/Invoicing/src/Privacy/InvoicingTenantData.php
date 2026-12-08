<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Privacy;

use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use Illuminate\Database\DatabaseManager;

final readonly class InvoicingTenantData implements TenantDataEraser
{
    public function __construct(private DatabaseManager $database) {}

    public function priority(): int
    {
        return 50;
    }

    public function eraseTenant(int $tenantId): ErasureOutcome
    {
        $deleted = 0;

        foreach ([
            'invoicing_api_calls',
            'invoicing_api_tokens',
            'invoicing_api_grants',
            'invoicing_provider_settings',
            'invoicing_nav_technical_user_settings',
        ] as $table) {
            $deleted += $this->database->table($table)->where('tenant_id', $tenantId)->delete();
        }

        $retained = $this->database->table('invoicing_invoices')->where('tenant_id', $tenantId)->count()
            + $this->database->table('invoicing_api_requests')->where('tenant_id', $tenantId)->count();

        return new ErasureOutcome(
            'invoicing',
            deleted: $deleted,
            retained: $retained,
            retentionBasis: $retained > 0 ? InvoiceBuyerPersonalDataEraser::RETENTION_BASIS : null,
        );
    }
}
