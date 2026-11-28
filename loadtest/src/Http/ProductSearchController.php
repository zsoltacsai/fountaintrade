<?php

declare(strict_types=1);

namespace LoadTest\Http;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class ProductSearchController
{
    public function __construct(private ConnectionInterface $db) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'barcode' => ['required_without:q', 'string', 'max:14'],
            'q' => ['required_without:barcode', 'string', 'min:2', 'max:60'],
        ]);

        $query = $this->db->table('lt_products')
            ->join('lt_stock', function ($join): void {
                $join->on('lt_stock.product_id', '=', 'lt_products.id')
                    ->on('lt_stock.tenant_id', '=', 'lt_products.tenant_id');
            })
            ->where('lt_products.tenant_id', ResolveTenant::tenantOf($request))
            ->select(['lt_products.id', 'lt_products.barcode', 'lt_products.name', 'lt_products.price', 'lt_products.vat_rate', 'lt_stock.quantity']);

        if (isset($validated['barcode'])) {
            $query->where('lt_products.barcode', $validated['barcode']);
        } else {
            $query->where('lt_products.name', 'like', addcslashes((string) $validated['q'], '%_\\').'%')
                ->orderBy('lt_products.name')
                ->limit(20);
        }

        return new JsonResponse(['data' => $query->get()]);
    }
}
