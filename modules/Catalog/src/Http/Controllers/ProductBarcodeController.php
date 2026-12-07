<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Controllers;

use App\Models\User;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Services\InternalBarcodeExhausted;
use FountainTrade\Catalog\Services\InternalBarcodeGenerator;
use FountainTrade\Catalog\Services\ProductBarcodeConflict;
use FountainTrade\Catalog\Services\ProductWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final readonly class ProductBarcodeController
{
    public function __construct(private InternalBarcodeGenerator $generator, private ProductWriter $writer) {}

    public function store(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $product->load('barcodes');

        if ($product->primaryBarcode() !== null) {
            throw ValidationException::withMessages(['barcode' => __('catalog::products.barcode_generation.already_has_barcode')]);
        }

        try {
            $barcode = $this->generator->next();
            $this->writer->assignBarcode($product, $barcode, $request->user() instanceof User ? $request->user()->id : null);
        } catch (InternalBarcodeExhausted|ProductBarcodeConflict) {
            throw ValidationException::withMessages(['barcode' => __('catalog::products.barcode_generation.failed')]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['barcode' => $barcode], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.barcode_generation.generated', ['barcode' => $barcode])]);

        return redirect()->route('catalog.products.index');
    }
}
