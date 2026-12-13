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
        $anonymized = $this->clear('manufacturing_completions', 'occurred_at', $tenantId, $recordedBefore, ['actor_id' => null, 'reason' => null], ['actor_id', 'reason'])
            + $this->clear('manufacturing_quality_checks', 'occurred_at', $tenantId, $recordedBefore, ['actor_id' => null, 'note' => null], ['actor_id', 'note']);

        return new ErasureOutcome('manufacturing_completions', anonymized: $anonymized);
    }

    /**
     * @param  array<string, null>  $values
     * @param  list<string>  $columns
     */
    private function clear(string $table, string $timeColumn, int $tenantId, CarbonImmutable $before, array $values, array $columns): int
    {
        $cleared = 0;

        do {
            $ids = $this->database->table($table)
                ->where('tenant_id', $tenantId)
                ->where($timeColumn, '<', $before)
                ->where(static function ($query) use ($columns): void {
                    foreach ($columns as $column) {
                        $query->orWhereNotNull($column);
                    }
                })
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->pluck('id')
                ->all();

            if ($ids === []) {
                break;
            }

            $cleared += $this->database->table($table)->whereIn('id', $ids)->update($values);
        } while (count($ids) === self::CHUNK);

        return $cleared;
    }
}
