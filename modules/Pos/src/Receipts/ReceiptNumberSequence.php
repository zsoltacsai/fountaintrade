<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Receipts;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use LogicException;
use stdClass;

final readonly class ReceiptNumberSequence
{
    public function __construct(private TenantContext $tenantContext) {}

    public function next(): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Receipt numbers must be allocated inside the document transaction.');
        }

        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);

        if ($tenantId <= 0) {
            throw new LogicException('Receipt numbers require a tenant context.');
        }

        $now = now();

        $sequence = $this->lockedSequence($tenantId);

        if ($sequence === null) {
            DB::table('pos_document_sequences')->insertOrIgnore([
                'tenant_id' => $tenantId,
                'prefix' => 'FT-',
                'next_number' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $sequence = $this->lockedSequence($tenantId);
        }

        if ($sequence === null || (int) $sequence->next_number <= 0) {
            throw new LogicException('Receipt number sequence is unavailable.');
        }

        $number = (int) $sequence->next_number;
        if ($number >= PHP_INT_MAX) {
            throw new LogicException('Receipt number sequence is exhausted.');
        }

        $prefix = (string) $sequence->prefix;
        $receiptNumber = $prefix.str_pad((string) $number, 6, '0', STR_PAD_LEFT);

        if (mb_strlen($receiptNumber) > 50) {
            throw new LogicException('Receipt number exceeds the supported format length.');
        }

        DB::table('pos_document_sequences')
            ->where('tenant_id', $tenantId)
            ->update([
                'next_number' => $number + 1,
                'updated_at' => $now,
            ]);

        return $receiptNumber;
    }

    private function lockedSequence(int $tenantId): ?stdClass
    {
        return DB::table('pos_document_sequences')
            ->where('tenant_id', $tenantId)
            ->lockForUpdate()
            ->first();
    }
}
