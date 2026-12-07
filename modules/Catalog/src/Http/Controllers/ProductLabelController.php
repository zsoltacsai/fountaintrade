<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Controllers;

use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Services\LinearBarcode;
use FountainTrade\Catalog\Services\ProductPricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class ProductLabelController
{
    private const int MAX_PRODUCTS = 100;

    private const int MAX_COPIES = 100;

    public function __construct(private ProductPricing $pricing) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('catalog.products.view');

        $ids = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0, (array) $request->query('ids', [])),
            static fn (int $id): bool => $id > 0,
        )));
        $copies = max(1, min($request->integer('copies', 1), self::MAX_COPIES));

        $labels = [];

        foreach (Product::query()->with('barcodes')->whereIn('id', array_slice($ids, 0, self::MAX_PRODUCTS))->orderBy('name')->orderBy('id')->get() as $product) {
            $barcode = $product->primaryBarcode();
            $currency = $product->price_currency ?? $this->pricing->currencyCode();

            $labels[] = [
                'product_id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'barcode' => $barcode,
                'barcode_svg' => $barcode === null ? null : LinearBarcode::svg($barcode),
                'price' => $product->sale_price_gross === null ? null : $this->pricing->major($product->sale_price_gross, $currency),
                'currency' => $currency,
            ];
        }

        $payload = ['labels' => $labels, 'copies' => $copies];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('catalog/Labels', $payload);
    }
}
