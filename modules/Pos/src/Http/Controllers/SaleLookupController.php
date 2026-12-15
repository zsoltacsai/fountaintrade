<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use FountainTrade\Core\Contracts\Vat\VatRateNotFound;
use FountainTrade\Pos\Contracts\InvalidSale;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Http\Requests\LookupBarcodeRequest;
use FountainTrade\Pos\Http\Requests\QuoteSaleRequest;
use FountainTrade\Pos\Http\Requests\SearchProductsRequest;
use FountainTrade\Pos\Sales\LookupStatus;
use FountainTrade\Pos\Sales\ProductLookup;
use FountainTrade\Pos\Sales\SaleQuote;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final readonly class SaleLookupController
{
    public function __construct(
        private ProductLookup $lookup,
        private SaleQuote $quotes,
    ) {}

    public function barcode(LookupBarcodeRequest $request): JsonResponse
    {
        Gate::authorize('pos.sales.sell');

        try {
            $result = $this->lookup->byCode(
                (string) $request->string('code'),
                $request->integer('location_id'),
                app()->getLocale(),
            );
        } catch (InvalidSale $exception) {
            return $this->invalidLocation($exception);
        }

        return match ($result['status']) {
            LookupStatus::Found => response()->json(['product' => $result['product']]),
            LookupStatus::Inactive => response()->json([
                'code' => LookupStatus::Inactive->value,
                'message' => __('pos::pos.till.errors.inactive'),
            ], 422),
            LookupStatus::Unknown => response()->json([
                'code' => LookupStatus::Unknown->value,
                'message' => __('pos::pos.till.errors.unknown'),
            ], 404),
        };
    }

    public function search(SearchProductsRequest $request): JsonResponse
    {
        Gate::authorize('pos.sales.sell');

        try {
            $products = $this->lookup->search(
                (string) $request->string('q'),
                $request->integer('location_id'),
                app()->getLocale(),
            );
        } catch (InvalidSale $exception) {
            return $this->invalidLocation($exception);
        }

        return response()->json(['products' => $products]);
    }

    public function quote(QuoteSaleRequest $request): JsonResponse
    {
        Gate::authorize('pos.sales.sell');

        /** @var array{lines: list<array{quantity: string, unit_price: string, vat_rate_code: string, price_basis?: string|null}>, payment_method: string, cash_received?: string|null} $validated */
        $validated = $request->validated();

        try {
            $quote = $this->quotes->calculate(
                $validated['lines'],
                PaymentMethod::from($validated['payment_method']),
                $validated['cash_received'] ?? null,
                app()->getLocale(),
            );
        } catch (InvalidSale|VatRateNotFound) {
            return response()->json([
                'message' => __('pos::pos.errors.invalid_line'),
                'errors' => ['lines' => [__('pos::pos.errors.invalid_line')]],
            ], 422);
        }

        return response()->json($quote);
    }

    private function invalidLocation(InvalidSale $exception): JsonResponse
    {
        $message = $exception->reason === 'inactive_location'
            ? __('pos::pos.errors.inactive_location')
            : __('pos::pos.errors.unknown_location');

        return response()->json([
            'message' => $message,
            'errors' => ['location_id' => [$message]],
        ], 422);
    }
}
