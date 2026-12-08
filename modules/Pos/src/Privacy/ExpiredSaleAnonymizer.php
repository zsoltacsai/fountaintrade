<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordAnonymizer;
use Illuminate\Database\DatabaseManager;

final readonly class ExpiredSaleAnonymizer implements ExpiredRecordAnonymizer
{
    public const string RULE_ID = 'pos.sales';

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
            $ids = $this->database->table('pos_sales')
                ->where('tenant_id', $tenantId)
                ->where('completed_at', '<', $recordedBefore)
                ->where(static function ($query): void {
                    $query->whereNotNull('customer_id')->orWhereNotNull('note')->orWhereNotNull('actor_id');
                })
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->pluck('id')
                ->all();

            if ($ids === []) {
                break;
            }

            $anonymized += $this->database->table('pos_sales')
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $ids)
                ->update(['customer_id' => null, 'note' => null, 'actor_id' => null]);
        } while (count($ids) === self::CHUNK);

        return new ErasureOutcome('pos_sales', anonymized: $anonymized);
    }
}
