<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordAnonymizer;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;

final readonly class ExpiredSaleAnonymizer implements ExpiredRecordAnonymizer
{
    public const string RULE_ID = 'pos.sales';

    public const string MARKER = '[anonymized]';

    private const int CHUNK = 1000;

    public function __construct(private DatabaseManager $database) {}

    public function ruleId(): string
    {
        return self::RULE_ID;
    }

    public function anonymizeBefore(int $tenantId, CarbonImmutable $recordedBefore): ErasureOutcome
    {
        $anonymized = $this->sales($tenantId, $recordedBefore)
            + $this->saleLines($tenantId, $recordedBefore)
            + $this->returns($tenantId, $recordedBefore)
            + $this->returnLines($tenantId, $recordedBefore)
            + $this->closings($tenantId, $recordedBefore);

        return new ErasureOutcome('pos_sales', anonymized: $anonymized);
    }

    private function sales(int $tenantId, CarbonImmutable $before): int
    {
        return $this->clear(
            'pos_sales',
            $this->database->table('pos_sales')
                ->where('tenant_id', $tenantId)
                ->where('completed_at', '<', $before)
                ->where(static function (Builder $query): void {
                    $query->whereNotNull('customer_id')->orWhereNotNull('note')->orWhereNotNull('actor_id');
                }),
            ['customer_id' => null, 'note' => null, 'actor_id' => null],
            'pos_sales.id',
        );
    }

    private function saleLines(int $tenantId, CarbonImmutable $before): int
    {
        return $this->clear(
            'pos_sale_lines',
            $this->database->table('pos_sale_lines')
                ->join('pos_sales', static function (JoinClause $join): void {
                    $join->on('pos_sales.tenant_id', '=', 'pos_sale_lines.tenant_id')->on('pos_sales.id', '=', 'pos_sale_lines.sale_id');
                })
                ->where('pos_sale_lines.tenant_id', $tenantId)
                ->where('pos_sales.completed_at', '<', $before)
                ->where('pos_sale_lines.description', '<>', self::MARKER),
            ['description' => self::MARKER],
            'pos_sale_lines.id',
        );
    }

    private function returns(int $tenantId, CarbonImmutable $before): int
    {
        return $this->clear(
            'pos_returns',
            $this->database->table('pos_returns')
                ->where('tenant_id', $tenantId)
                ->where('returned_at', '<', $before)
                ->where(static function (Builder $query): void {
                    $query->whereNotNull('reason')->orWhereNotNull('actor_id');
                }),
            ['reason' => null, 'actor_id' => null],
            'pos_returns.id',
        );
    }

    private function returnLines(int $tenantId, CarbonImmutable $before): int
    {
        return $this->clear(
            'pos_return_lines',
            $this->database->table('pos_return_lines')
                ->join('pos_returns', static function (JoinClause $join): void {
                    $join->on('pos_returns.tenant_id', '=', 'pos_return_lines.tenant_id')->on('pos_returns.id', '=', 'pos_return_lines.return_id');
                })
                ->where('pos_return_lines.tenant_id', $tenantId)
                ->where('pos_returns.returned_at', '<', $before)
                ->where('pos_return_lines.description', '<>', self::MARKER),
            ['description' => self::MARKER],
            'pos_return_lines.id',
        );
    }

    private function closings(int $tenantId, CarbonImmutable $before): int
    {
        return $this->clear(
            'pos_daily_closings',
            $this->database->table('pos_daily_closings')
                ->where('tenant_id', $tenantId)
                ->where('closing_date', '<', $before->toDateString())
                ->where(static function (Builder $query): void {
                    $query->whereNotNull('note')->orWhereNotNull('actor_id');
                }),
            ['note' => null, 'actor_id' => null],
            'pos_daily_closings.id',
        );
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function clear(string $table, Builder $query, array $values, string $idColumn): int
    {
        $cleared = 0;

        do {
            $ids = (clone $query)->orderBy($idColumn)->limit(self::CHUNK)->pluck($idColumn)->all();

            if ($ids === []) {
                break;
            }

            $cleared += $this->database->table($table)->whereIn('id', $ids)->update($values);
        } while (count($ids) === self::CHUNK);

        return $cleared;
    }
}
