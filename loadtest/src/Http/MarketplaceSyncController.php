<?php

declare(strict_types=1);

namespace LoadTest\Http;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class MarketplaceSyncController
{
    public function __construct(private ConnectionInterface $db) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'batch' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'after' => ['sometimes', 'integer', 'min:0'],
            'latency_ms' => ['sometimes', 'integer', 'min:0', 'max:2000'],
        ]);

        $tenantId = ResolveTenant::tenantOf($request);
        $batch = (int) ($validated['batch'] ?? 200);
        $after = (int) ($validated['after'] ?? 0);
        $latency = (int) ($validated['latency_ms'] ?? 40);

        $rows = $this->db->table('lt_products')
            ->join('lt_stock', function ($join): void {
                $join->on('lt_stock.product_id', '=', 'lt_products.id')
                    ->on('lt_stock.tenant_id', '=', 'lt_products.tenant_id');
            })
            ->where('lt_products.tenant_id', $tenantId)
            ->where('lt_products.id', '>', $after)
            ->orderBy('lt_products.id')
            ->limit($batch)
            ->get(['lt_products.id', 'lt_products.sku', 'lt_products.price', 'lt_stock.quantity']);

        $payload = json_encode($rows->map(fn (object $row): array => [
            'sku' => $row->sku,
            'price' => (int) $row->price,
            'quantity' => (string) $row->quantity,
        ])->all(), JSON_THROW_ON_ERROR);

        usleep($latency * 1000);

        $ids = $rows->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();

        if ($ids !== []) {
            $this->db->table('lt_products')
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $ids)
                ->update(['updated_at' => CarbonImmutable::now()->toDateTimeString()]);
        }

        return new JsonResponse([
            'synced' => count($ids),
            'next_cursor' => $ids === [] ? null : max($ids),
            'payload_bytes' => strlen($payload),
        ]);
    }
}
