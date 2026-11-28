<?php

declare(strict_types=1);

namespace LoadTest\Http;

use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use LoadTest\Data\Catalog;
use Symfony\Component\HttpFoundation\Response;

final readonly class SaleController
{
    private const int PER_PAGE = 50;

    public function __construct(private ConnectionInterface $db) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);

        $page = (int) ($validated['page'] ?? 1);

        $sales = $this->db->table('lt_sales')
            ->where('tenant_id', ResolveTenant::tenantOf($request))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->offset(($page - 1) * self::PER_PAGE)
            ->limit(self::PER_PAGE + 1)
            ->get(['id', 'register_no', 'receipt_no', 'item_count', 'total', 'vat_total', 'payment_method', 'created_at']);

        return new JsonResponse([
            'data' => $sales->take(self::PER_PAGE)->values(),
            'page' => $page,
            'has_more' => $sales->count() > self::PER_PAGE,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'register_no' => ['required', 'integer', 'min:1', 'max:255'],
            'payment_method' => ['required', 'integer', 'in:1,2'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.product_id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        $tenantId = ResolveTenant::tenantOf($request);

        /** @var array<int, int> $quantities */
        $quantities = [];

        foreach ($validated['items'] as $item) {
            $productId = (int) $item['product_id'];
            $quantities[$productId] = ($quantities[$productId] ?? 0) + (int) $item['quantity'];
        }

        ksort($quantities);

        $sale = $this->db->transaction(
            fn (): array => $this->recordSale($tenantId, (int) $validated['register_no'], (int) $validated['payment_method'], $quantities),
            3,
        );

        return new JsonResponse($sale, Response::HTTP_CREATED);
    }

    /**
     * @param  array<int, int>  $quantities
     * @return array{id: int, receipt_no: int, total: int}
     */
    private function recordSale(int $tenantId, int $registerNo, int $paymentMethod, array $quantities): array
    {
        $now = CarbonImmutable::now()->toDateTimeString();
        $productIds = array_keys($quantities);

        $register = $this->db->table('lt_registers')
            ->where('tenant_id', $tenantId)
            ->where('register_no', $registerNo)
            ->lockForUpdate()
            ->first(['id', 'last_receipt_no']);

        if ($register === null) {
            throw ValidationException::withMessages(['register_no' => 'Unknown register.']);
        }

        $products = $this->db->table('lt_products')
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $productIds)
            ->get(['id', 'price', 'vat_rate'])
            ->keyBy('id');

        if ($products->count() !== count($productIds)) {
            throw ValidationException::withMessages(['items' => 'Unknown product.']);
        }

        $stock = $this->db->table('lt_stock')
            ->where('tenant_id', $tenantId)
            ->where('location_id', Catalog::LOCATION_ID)
            ->whereIn('product_id', $productIds)
            ->orderBy('product_id')
            ->lockForUpdate()
            ->get(['id', 'product_id'])
            ->keyBy('product_id');

        if ($stock->count() !== count($productIds)) {
            throw ValidationException::withMessages(['items' => 'Missing stock record.']);
        }

        foreach ($quantities as $productId => $quantity) {
            $this->db->table('lt_stock')
                ->where('id', $stock[$productId]->id)
                ->decrement('quantity', $quantity, ['updated_at' => $now]);
        }

        $receiptNo = (int) $register->last_receipt_no + 1;

        $this->db->table('lt_registers')->where('id', $register->id)->update(['last_receipt_no' => $receiptNo]);

        $lines = [];
        $total = 0;
        $vatTotal = 0;

        foreach ($quantities as $productId => $quantity) {
            $product = $products[$productId];
            $lineTotal = (int) $product->price * $quantity;
            $vatAmount = (int) round($lineTotal * (int) $product->vat_rate / (10000 + (int) $product->vat_rate));
            $total += $lineTotal;
            $vatTotal += $vatAmount;
            $lines[] = [
                'tenant_id' => $tenantId,
                'product_id' => $productId,
                'quantity' => $quantity,
                'unit_price' => (int) $product->price,
                'line_total' => $lineTotal,
                'vat_amount' => $vatAmount,
                'vat_rate' => (int) $product->vat_rate,
            ];
        }

        $saleId = (int) $this->db->table('lt_sales')->insertGetId([
            'tenant_id' => $tenantId,
            'register_no' => $registerNo,
            'receipt_no' => $receiptNo,
            'item_count' => count($lines),
            'total' => $total,
            'vat_total' => $vatTotal,
            'payment_method' => $paymentMethod,
            'created_at' => $now,
        ]);

        $this->db->table('lt_sale_items')->insert(array_map(
            fn (array $line): array => ['sale_id' => $saleId] + $line,
            $lines,
        ));

        $this->db->table('lt_stock_movements')->insert(array_map(
            fn (array $line): array => [
                'tenant_id' => $tenantId,
                'product_id' => $line['product_id'],
                'location_id' => Catalog::LOCATION_ID,
                'quantity' => -$line['quantity'],
                'type' => Catalog::MOVEMENT_SALE,
                'reference_id' => $saleId,
                'created_at' => $now,
            ],
            $lines,
        ));

        return ['id' => $saleId, 'receipt_no' => $receiptNo, 'total' => $total];
    }
}
