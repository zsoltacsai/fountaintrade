<?php

declare(strict_types=1);

namespace LoadTest\Data;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use RuntimeException;
use Throwable;

final class DataGenerator
{
    public const array TABLES = [
        'lt_stock_movements',
        'lt_sale_items',
        'lt_sales',
        'lt_stock',
        'lt_products',
        'lt_registers',
        'lt_tenants',
    ];

    private const int MAX_ITEMS_PER_SALE = 5;

    private const int ITEM_SLOTS_PER_SALE = 8;

    private const string SALES_BY_DAY = 'lt_sales_tenant_id_created_at_index';

    private const string ITEMS_BY_SALE = 'lt_sale_items_tenant_id_sale_id_index';

    private const int SALE_MOVEMENT_ID_BASE = 1 << 32;

    private const int RECEIPT_MOVEMENT_ID_BASE = 1 << 33;

    public function __construct(private readonly ConnectionInterface $db) {}

    /**
     * @param  Closure(string, float): void  $progress
     */
    public function generate(GenerationOptions $options, Closure $progress): void
    {
        $this->prepare($options, $progress);
        $this->generateDays($options, null, $progress);
        $this->finish($progress);
    }

    /**
     * @param  Closure(string, float): void  $progress
     */
    public function prepare(GenerationOptions $options, Closure $progress): void
    {
        $this->timed('reset', $progress, fn () => $this->reset());
        $this->timed('tenants', $progress, fn () => $this->createTenants($options));
        $this->timed('products', $progress, fn () => $this->createProducts($options));
        $this->timed('stock', $progress, fn () => $this->createStock($options));
    }

    /**
     * @param  list<int>|null  $tenantIds
     * @param  Closure(string, float): void  $progress
     */
    public function generateDays(GenerationOptions $options, ?array $tenantIds, Closure $progress): void
    {
        $scope = $this->tenantScope($tenantIds ?? $this->allTenantIds());
        $this->db->statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        $maxDailySales = (int) ceil(((int) $this->db->table('lt_tenants')->max('sales_per_day')) * 1.2 * 1.2) + 1;
        $maxReceipts = (int) ceil(((int) $this->db->table('lt_tenants')->max('product_count')) * 0.05);
        $stride = $this->createSlotPlan();
        $started = microtime(true);
        $stepStarted = $started;

        for ($day = 0; $day < $options->days; $day++) {
            $date = $options->firstDay()->addDays($day);
            $this->createDay($day, $date, $maxDailySales, $scope, $stride);

            if ($date->dayOfWeek === CarbonImmutable::MONDAY) {
                $this->createReceipts($day, $date, $maxReceipts, $scope, $options->tenants);
            }

            if (($day + 1) % 10 === 0 || $day + 1 === $options->days) {
                $now = microtime(true);
                $progress(sprintf('days %d/%d step %.1f', $day + 1, $options->days, $now - $stepStarted), $now - $started);
                $stepStarted = $now;
            }
        }

        $this->db->statement('DROP TEMPORARY TABLE IF EXISTS lt_slot_plan');
    }

    private function createSlotPlan(): int
    {
        $this->db->statement('DROP TEMPORARY TABLE IF EXISTS lt_slot_plan');
        $this->db->statement('CREATE TEMPORARY TABLE lt_slot_plan (tenant_id INT UNSIGNED NOT NULL PRIMARY KEY, slot_start BIGINT UNSIGNED NOT NULL)');

        $next = 0;
        $rows = [];

        foreach ($this->db->table('lt_tenants')->orderBy('id')->get(['id', 'sales_per_day']) as $tenant) {
            $rows[] = ['tenant_id' => (int) $tenant->id, 'slot_start' => $next];
            $next += (int) ceil(((int) $tenant->sales_per_day) * 1.2 * 1.2) + 1;
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            $this->db->table('lt_slot_plan')->insert($chunk);
        }

        return $next;
    }

    /**
     * @param  Closure(string, float): void  $progress
     */
    public function finish(Closure $progress): void
    {
        $this->timed('analyze', $progress, fn () => $this->analyze());
    }

    /**
     * @return list<list<int>>
     */
    public function partitionTenants(int $workers): array
    {
        $partitions = array_fill(0, max(1, $workers), []);
        $loads = array_fill(0, max(1, $workers), 0);

        $tenants = $this->db->table('lt_tenants')->orderByDesc('sales_per_day')->orderBy('id')->get(['id', 'sales_per_day']);

        foreach ($tenants as $tenant) {
            $lightest = array_search(min($loads), $loads, true);
            $partitions[$lightest][] = (int) $tenant->id;
            $loads[$lightest] += (int) $tenant->sales_per_day;
        }

        return array_values(array_filter(array_map(function (array $ids): array {
            sort($ids);

            return $ids;
        }, $partitions), fn (array $ids): bool => $ids !== []));
    }

    /**
     * @param  array<int, int>  $tenantIds
     */
    private function tenantScope(array $tenantIds): string
    {
        return implode(', ', array_map('intval', $tenantIds));
    }

    /**
     * @return list<int>
     */
    private function allTenantIds(): array
    {
        return array_values($this->db->table('lt_tenants')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }

    private function reset(): void
    {
        foreach (self::TABLES as $table) {
            $this->db->statement("TRUNCATE TABLE {$table}");
        }
    }

    private function createTenants(GenerationOptions $options): void
    {
        $now = CarbonImmutable::now();
        $tenants = [];
        $registers = [];

        for ($id = 1; $id <= $options->tenants; $id++) {
            $size = TenantSize::forTenant($id);
            $tenants[] = [
                'id' => $id,
                'size' => $size->value,
                'product_count' => $options->productCount($size),
                'sales_per_day' => $options->salesPerDay($size),
                'registers' => $size->registers(),
                'created_at' => $now,
            ];

            for ($register = 1; $register <= $size->registers(); $register++) {
                $registers[] = ['tenant_id' => $id, 'register_no' => $register, 'last_receipt_no' => 0];
            }
        }

        foreach (array_chunk($tenants, 500) as $chunk) {
            $this->db->table('lt_tenants')->insert($chunk);
        }

        foreach (array_chunk($registers, 500) as $chunk) {
            $this->db->table('lt_registers')->insert($chunk);
        }
    }

    private function createProducts(GenerationOptions $options): void
    {
        $sequence = $this->sequence((int) $this->db->table('lt_tenants')->max('product_count'));
        $nouns = $this->eltList(Catalog::NOUNS);
        $adjectives = $this->eltList(Catalog::ADJECTIVES);
        $vatRates = implode(', ', Catalog::VAT_RATES);
        $nounCount = count(Catalog::NOUNS);
        $adjectiveCount = count(Catalog::ADJECTIVES);
        $vatCount = count(Catalog::VAT_RATES);
        $timestamp = $options->firstDay()->toDateTimeString();

        $tenants = $this->db->table('lt_tenants')->orderBy('id')->get(['id', 'product_count']);

        foreach ($tenants as $tenant) {
            $this->db->statement(
                "INSERT INTO lt_products (tenant_id, sku, barcode, name, price, vat_rate, created_at, updated_at)
                SELECT t.id,
                    CONCAT('SKU-', LPAD(s.seq, 6, '0')),
                    CONCAT('2', LPAD(t.id, 5, '0'), LPAD(s.seq, 7, '0')),
                    CONCAT(ELT(1 + s.seq % {$nounCount}, {$nouns}), ' ', ELT(1 + FLOOR(s.seq / {$nounCount}) % {$adjectiveCount}, {$adjectives}), ' ', LPAD(s.seq, 6, '0')),
                    (100 + CRC32(CONCAT(t.id, 'p', s.seq)) % 19900) * 100,
                    ELT(1 + s.seq % {$vatCount}, {$vatRates}),
                    ?, ?
                FROM lt_tenants t
                JOIN {$sequence} s ON s.seq <= t.product_count
                WHERE t.id = ?
                ORDER BY s.seq",
                [$timestamp, $timestamp, $tenant->id],
            );

            $range = $this->db->table('lt_products')
                ->where('tenant_id', $tenant->id)
                ->selectRaw('MIN(id) AS first_id, MAX(id) AS last_id, COUNT(*) AS total')
                ->first();

            if ($range === null || (int) $range->last_id - (int) $range->first_id + 1 !== (int) $tenant->product_count || (int) $range->total !== (int) $tenant->product_count) {
                throw new RuntimeException("Product ids of tenant {$tenant->id} are not contiguous.");
            }

            $this->db->table('lt_tenants')->where('id', $tenant->id)->update(['first_product_id' => $range->first_id]);
        }
    }

    private function createStock(GenerationOptions $options): void
    {
        $timestamp = $options->firstDay()->toDateTimeString();
        $location = Catalog::LOCATION_ID;
        $opening = Catalog::OPENING_STOCK;

        $this->db->statement(
            "INSERT INTO lt_stock (tenant_id, product_id, location_id, quantity, updated_at)
            SELECT tenant_id, id, {$location}, {$opening}, ? FROM lt_products ORDER BY id",
            [$timestamp],
        );

        $this->db->statement(
            'INSERT INTO lt_stock_movements (tenant_id, product_id, location_id, quantity, type, reference_id, created_at)
            SELECT tenant_id, id, '.$location.', '.$opening.', '.Catalog::MOVEMENT_OPENING.', NULL, ? FROM lt_products ORDER BY id',
            [$timestamp],
        );
    }

    private function createDay(int $day, CarbonImmutable $date, int $maxDailySales, string $scope, int $stride): void
    {
        $sequence = $this->sequence($maxDailySales);
        $items = $this->sequence(self::MAX_ITEMS_PER_SALE);
        $weekdayFactor = match ($date->dayOfWeek) {
            CarbonImmutable::SATURDAY => 1.2,
            CarbonImmutable::SUNDAY => 0.6,
            default => 1.0,
        };
        $maxItems = self::MAX_ITEMS_PER_SALE;
        $itemSlots = self::ITEM_SLOTS_PER_SALE;
        $movementBase = self::SALE_MOVEMENT_ID_BASE;
        $dayStart = $date->startOfDay()->toDateTimeString();
        $dayEnd = $date->startOfDay()->addDay()->toDateTimeString();
        $tenantFilter = "WHERE t.id IN ({$scope})";
        $salesFilter = "AND s.tenant_id IN ({$scope})";
        $registerFilter = "WHERE r.tenant_id IN ({$scope})";
        $salesIndex = self::SALES_BY_DAY;
        $itemsIndex = self::ITEMS_BY_SALE;

        $this->execute(
            "INSERT INTO lt_sales (id, tenant_id, register_no, receipt_no, item_count, total, vat_total, payment_method, created_at)
            SELECT x.id, x.tenant_id, x.register_no,
                r.last_receipt_no + ROW_NUMBER() OVER (PARTITION BY x.tenant_id, x.register_no ORDER BY x.created_at, x.seq),
                x.item_count, 0, 0, x.payment_method, x.created_at
            FROM (
                SELECT t.id AS tenant_id, s.seq, ? * {$stride} + p.slot_start + s.seq AS id,
                    1 + s.seq % t.registers AS register_no,
                    1 + CRC32(CONCAT(t.id, ':', ?, ':', s.seq)) % {$maxItems} AS item_count,
                    IF(CRC32(CONCAT(s.seq, ':', t.id, ':', ?)) % 10 < 6, 1, 2) AS payment_method,
                    ? + INTERVAL (28800 + CRC32(CONCAT(?, ':', s.seq, ':', t.id)) % 43200) SECOND AS created_at
                FROM lt_tenants t
                JOIN lt_slot_plan p ON p.tenant_id = t.id
                JOIN {$sequence} s ON s.seq <= ROUND(t.sales_per_day * ? * (80 + CRC32(CONCAT(t.id, '/', ?)) % 41) / 100)
                {$tenantFilter}
            ) x
            JOIN lt_registers r ON r.tenant_id = x.tenant_id AND r.register_no = x.register_no
            ORDER BY x.id",
            [$day, $day, $day, $date->toDateTimeString(), $day, $weekdayFactor, $day],
        );

        $this->execute(
            "UPDATE lt_registers r
            SET r.last_receipt_no = COALESCE((
                SELECT MAX(s.receipt_no) FROM lt_sales s FORCE INDEX ({$salesIndex})
                WHERE s.tenant_id = r.tenant_id AND s.register_no = r.register_no AND s.created_at >= ? AND s.created_at < ?
            ), r.last_receipt_no)
            {$registerFilter}",
            [$dayStart, $dayEnd],
        );

        $this->execute(
            "INSERT INTO lt_sale_items (id, tenant_id, sale_id, product_id, quantity, unit_price, line_total, vat_amount, vat_rate)
            SELECT STRAIGHT_JOIN x.sale_id * {$itemSlots} + x.line, x.tenant_id, x.sale_id, p.id, x.quantity, p.price, p.price * x.quantity,
                ROUND(p.price * x.quantity * p.vat_rate / (10000 + p.vat_rate)), p.vat_rate
            FROM (
                SELECT STRAIGHT_JOIN s.tenant_id, s.id AS sale_id, k.seq AS line,
                    t.first_product_id + FLOOR(POW((CRC32(CONCAT(s.tenant_id, ':', s.register_no, ':', s.receipt_no, '#', k.seq)) % 1000000) / 1000000, 2) * t.product_count) AS product_id,
                    IF(CRC32(CONCAT(k.seq, '#', s.receipt_no, ':', s.register_no, ':', s.tenant_id)) % 10 = 0, 2, 1) AS quantity
                FROM lt_sales s FORCE INDEX ({$salesIndex})
                JOIN {$items} k ON k.seq <= s.item_count
                JOIN lt_tenants t ON t.id = s.tenant_id
                WHERE s.created_at >= ? AND s.created_at < ? {$salesFilter}
            ) x
            JOIN lt_products p ON p.id = x.product_id
            ORDER BY x.sale_id, x.line",
            [$dayStart, $dayEnd],
        );

        $this->execute(
            "UPDATE lt_sales s FORCE INDEX ({$salesIndex})
            SET s.total = (SELECT SUM(i.line_total) FROM lt_sale_items i FORCE INDEX ({$itemsIndex}) WHERE i.tenant_id = s.tenant_id AND i.sale_id = s.id),
                s.vat_total = (SELECT SUM(i.vat_amount) FROM lt_sale_items i FORCE INDEX ({$itemsIndex}) WHERE i.tenant_id = s.tenant_id AND i.sale_id = s.id)
            WHERE s.created_at >= ? AND s.created_at < ? {$salesFilter}",
            [$dayStart, $dayEnd],
        );

        $this->execute(
            'INSERT INTO lt_stock_movements (id, tenant_id, product_id, location_id, quantity, type, reference_id, created_at)
            SELECT STRAIGHT_JOIN '.$movementBase.' + i.id, i.tenant_id, i.product_id, '.Catalog::LOCATION_ID.', -i.quantity, '.Catalog::MOVEMENT_SALE.", i.sale_id, s.created_at
            FROM lt_sales s FORCE INDEX ({$salesIndex})
            JOIN lt_sale_items i FORCE INDEX ({$itemsIndex}) ON i.tenant_id = s.tenant_id AND i.sale_id = s.id
            WHERE s.created_at >= ? AND s.created_at < ? {$salesFilter}
            ORDER BY i.id",
            [$dayStart, $dayEnd],
        );
    }

    private function createReceipts(int $day, CarbonImmutable $date, int $maxReceipts, string $scope, int $tenants): void
    {
        $sequence = $this->sequence(max(1, $maxReceipts));
        $tenantFilter = "WHERE t.id IN ({$scope})";
        $base = self::RECEIPT_MOVEMENT_ID_BASE + $day * ($tenants + 1) * ($maxReceipts + 1);
        $rowSlots = $maxReceipts + 1;

        $this->execute(
            "INSERT INTO lt_stock_movements (id, tenant_id, product_id, location_id, quantity, type, reference_id, created_at)
            SELECT {$base} + t.id * {$rowSlots} + s.seq, t.id, t.first_product_id + CRC32(CONCAT(t.id, 'r', ?, 'r', s.seq)) % t.product_count, ".Catalog::LOCATION_ID.', 24, '.Catalog::MOVEMENT_RECEIPT.", NULL, ? + INTERVAL 7 HOUR
            FROM lt_tenants t
            JOIN {$sequence} s ON s.seq <= CEIL(t.product_count * 0.05)
            {$tenantFilter}
            ORDER BY t.id, s.seq",
            [$day, $date->toDateTimeString()],
        );
    }

    /**
     * @param  list<int|string|float>  $bindings
     */
    private function execute(string $sql, array $bindings): void
    {
        retry(
            5,
            fn () => $this->db->statement($sql, $bindings),
            200,
            fn (Throwable $exception): bool => $exception instanceof QueryException && in_array((int) ($exception->errorInfo[1] ?? 0), [1020, 1205, 1213], true),
        );
    }

    private function analyze(): void
    {
        $this->db->select('ANALYZE TABLE '.implode(', ', self::TABLES));
    }

    /**
     * @param  Closure(string, float): void  $progress
     * @param  Closure(): void  $step
     */
    private function timed(string $phase, Closure $progress, Closure $step): void
    {
        $started = microtime(true);
        $step();
        $progress($phase, microtime(true) - $started);
    }

    private function sequence(int $max): string
    {
        return 'seq_1_to_'.max(1, $max);
    }

    /**
     * @param  list<string>  $words
     */
    private function eltList(array $words): string
    {
        return implode(', ', array_map(fn (string $word): string => "'{$word}'", $words));
    }
}
