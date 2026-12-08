<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordAnonymizer;
use Illuminate\Database\DatabaseManager;

final readonly class ExpiredReceiptAnonymizer implements ExpiredRecordAnonymizer
{
    public const string RULE_ID = 'purchasing.receipts';

    private const int CHUNK = 1000;

    public function __construct(private DatabaseManager $database) {}

    public function ruleId(): string
    {
        return self::RULE_ID;
    }

    public function anonymizeBefore(int $tenantId, CarbonImmutable $recordedBefore): ErasureOutcome
    {
        $anonymized = 0;

        do {
            $ids = $this->database->table('purchasing_receipts')
                ->where('tenant_id', $tenantId)
                ->where('received_at', '<', $recordedBefore)
                ->where(static function ($query): void {
                    $query->whereNotNull('supplier_id')
                        ->orWhereNotNull('supplier_name')
                        ->orWhereNotNull('note')
                        ->orWhereNotNull('actor_id');
                })
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->pluck('id')
                ->all();

            if ($ids === []) {
                break;
            }

            $anonymized += $this->database->table('purchasing_receipts')
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $ids)
                ->update(['supplier_id' => null, 'supplier_name' => null, 'note' => null, 'actor_id' => null]);
        } while (count($ids) === self::CHUNK);

        return new ErasureOutcome('purchasing_receipts', anonymized: $anonymized);
    }
}
