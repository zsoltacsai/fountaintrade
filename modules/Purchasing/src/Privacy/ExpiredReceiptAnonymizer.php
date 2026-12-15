<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\ExpiredRecordAnonymizer;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;

final readonly class ExpiredReceiptAnonymizer implements ExpiredRecordAnonymizer
{
    public const string RULE_ID = 'purchasing.receipts';

    public const string MARKER = '[anonymized]';

    private const int CHUNK = 1000;

    public function __construct(private DatabaseManager $database) {}

    public function ruleId(): string
    {
        return self::RULE_ID;
    }

    public function anonymizeBefore(int $tenantId, CarbonImmutable $recordedBefore): ErasureOutcome
    {
        $anonymized = $this->clear(
            'purchasing_receipts',
            $this->database->table('purchasing_receipts')
                ->where('tenant_id', $tenantId)
                ->where('received_at', '<', $recordedBefore)
                ->where(static function (Builder $query): void {
                    $query->whereNotNull('supplier_id')
                        ->orWhereNotNull('supplier_name')
                        ->orWhereNotNull('note')
                        ->orWhereNotNull('delivery_note_number')
                        ->orWhereNotNull('delivery_note_override_reason')
                        ->orWhereNotNull('actor_id');
                }),
            ['supplier_id' => null, 'supplier_name' => null, 'note' => null, 'delivery_note_number' => null, 'delivery_note_override_reason' => null, 'actor_id' => null],
            'purchasing_receipts.id',
        ) + $this->clear(
            'purchasing_receipt_lines',
            $this->database->table('purchasing_receipt_lines')
                ->join('purchasing_receipts', static function (JoinClause $join): void {
                    $join->on('purchasing_receipts.tenant_id', '=', 'purchasing_receipt_lines.tenant_id')
                        ->on('purchasing_receipts.id', '=', 'purchasing_receipt_lines.receipt_id');
                })
                ->where('purchasing_receipt_lines.tenant_id', $tenantId)
                ->where('purchasing_receipts.received_at', '<', $recordedBefore)
                ->where('purchasing_receipt_lines.description', '<>', self::MARKER),
            ['description' => self::MARKER],
            'purchasing_receipt_lines.id',
        );

        $anonymized += $this->clear(
            'purchasing_receipt_reversals',
            $this->database->table('purchasing_receipt_reversals')
                ->where('tenant_id', $tenantId)
                ->where('reversed_at', '<', $recordedBefore)
                ->where(static function (Builder $query): void {
                    $query->whereNotNull('reason')->orWhereNotNull('actor_id');
                }),
            ['reason' => null, 'actor_id' => null],
            'purchasing_receipt_reversals.id',
        );

        $anonymized += $this->clear(
            'purchasing_orders',
            $this->database->table('purchasing_orders')
                ->where('tenant_id', $tenantId)
                ->where('created_at', '<', $recordedBefore)
                ->where(static function (Builder $query): void {
                    $query->whereNotNull('supplier_id')
                        ->orWhereNotNull('supplier_name')
                        ->orWhereNotNull('note')
                        ->orWhereNotNull('close_reason')
                        ->orWhereNotNull('closed_by')
                        ->orWhereNotNull('actor_id');
                }),
            ['supplier_id' => null, 'supplier_name' => null, 'note' => null, 'close_reason' => null, 'closed_by' => null, 'actor_id' => null],
            'purchasing_orders.id',
        ) + $this->clear(
            'purchasing_order_lines',
            $this->database->table('purchasing_order_lines')
                ->join('purchasing_orders', static function (JoinClause $join): void {
                    $join->on('purchasing_orders.tenant_id', '=', 'purchasing_order_lines.tenant_id')
                        ->on('purchasing_orders.id', '=', 'purchasing_order_lines.order_id');
                })
                ->where('purchasing_order_lines.tenant_id', $tenantId)
                ->where('purchasing_orders.created_at', '<', $recordedBefore)
                ->where('purchasing_order_lines.description', '<>', self::MARKER),
            ['description' => self::MARKER],
            'purchasing_order_lines.id',
        );

        return new ErasureOutcome('purchasing_receipts', anonymized: $anonymized);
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
