<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordAnonymizer;
use Illuminate\Database\DatabaseManager;

final readonly class ExpiredCompletionAnonymizer implements ExpiredRecordAnonymizer
{
    public const string RULE_ID = 'manufacturing.completions';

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
            $ids = $this->database->table('manufacturing_completions')
                ->where('tenant_id', $tenantId)
                ->where('occurred_at', '<', $recordedBefore)
                ->where(static function ($query): void {
                    $query->whereNotNull('actor_id')->orWhereNotNull('reason');
                })
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->pluck('id')
                ->all();

            if ($ids === []) {
                break;
            }

            $anonymized += $this->database->table('manufacturing_completions')->whereIn('id', $ids)->update(['actor_id' => null, 'reason' => null]);
        } while (count($ids) === self::CHUNK);

        return new ErasureOutcome('manufacturing_completions', anonymized: $anonymized);
    }
}
