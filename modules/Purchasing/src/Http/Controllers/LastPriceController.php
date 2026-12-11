<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http\Controllers;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Purchasing\Contracts\InvalidPurchase;
use FountainTrade\Purchasing\Http\PurchaseErrors;
use FountainTrade\Purchasing\Purchasing\LastPurchasePrices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

final readonly class LastPriceController
{
    public function __construct(
        private ProductCatalog $products,
        private LastPurchasePrices $prices,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('purchasing.view');

        /** @var array{sku: string, supplier_id?: int|null} $input */
        $input = Validator::make($request->query(), [
            'sku' => ['required', 'string', 'max:64'],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        $product = $this->products->findBySku(trim($input['sku']));

        if ($product === null) {
            return response()->json(['last_price' => null]);
        }

        try {
            $price = $this->prices->forProducts([$product->id], isset($input['supplier_id']) ? (int) $input['supplier_id'] : null)[$product->id] ?? null;
        } catch (InvalidPurchase $exception) {
            throw PurchaseErrors::toValidation($exception);
        }

        if ($price === null) {
            return response()->json(['last_price' => null]);
        }

        $cost = Money::ofMinor($price->unitCostNet, $price->currencyCode);

        return response()->json(['last_price' => [
            'product_id' => $price->productId,
            'unit_cost' => $cost->majorAmount(),
            'unit_cost_net_formatted' => $cost->format(app()->getLocale()),
            'vat_rate_bp' => $price->vatRateBasisPoints,
            'currency' => $price->currencyCode,
            'receipt_id' => $price->receiptId,
            'supplier_id' => $price->supplierId,
            'supplier_name' => $price->supplierName,
            'received_at' => $price->receivedAt->toIso8601String(),
            'same_supplier' => $price->fromRequestedSupplier,
        ]]);
    }
}
