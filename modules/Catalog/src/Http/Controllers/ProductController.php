<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Http\Controllers;

use App\Models\User;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Contracts\ProductUnit;
use FountainTrade\Catalog\Http\Requests\StoreProductRequest;
use FountainTrade\Catalog\Http\Requests\UpdateProductRequest;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductBrand;
use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Catalog\Services\ProductArchiving;
use FountainTrade\Catalog\Services\ProductAttributeChecks;
use FountainTrade\Catalog\Services\ProductBarcodeConflict;
use FountainTrade\Catalog\Services\ProductPricing;
use FountainTrade\Catalog\Services\ProductQuota;
use FountainTrade\Catalog\Services\ProductWriter;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class ProductController
{
    private const int PAGE_SIZE = 50;

    public function __construct(private ProductPricing $pricing, private ProductAttributeChecks $checks, private ProductQuota $quota) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('catalog.products.view');

        $filters = $this->filters($request);

        $query = Product::query()->with(['category', 'brand', 'barcodes'])->withCount('variants');

        if ($filters['q'] !== '') {
            $query->matching($filters['q']);
        }

        if ($filters['brand_id'] !== null) {
            $query->where('brand_id', $filters['brand_id']);
        }

        if ($filters['type'] !== null) {
            $query->where('type', $filters['type']);
        }

        if ($filters['category_id'] !== null) {
            $query->where('category_id', $filters['category_id']);
        }

        if ($filters['active'] !== null) {
            $query->where('active', $filters['active']);
        }

        if ($filters['archived']) {
            $query->onlyTrashed();
        }

        $page = $query->orderBy('name')->orderBy('id')->paginate(self::PAGE_SIZE)->withQueryString();

        $products = array_values(array_map(fn (Product $product): array => $this->serialize($product), $page->items()));
        $pagination = ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()];

        $types = self::typeOptions();
        $categories = ProductCategory::query()->orderBy('name')->get(['id', 'name']);
        $brands = ProductBrand::query()->orderBy('name')->get(['id', 'name']);
        $units = self::unitOptions();
        $vatRates = $this->vatRateOptions();
        $currency = $this->pricing->currencyCode();

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['products' => $products, 'pagination' => $pagination, 'filters' => $filters, 'types' => $types, 'categories' => $categories, 'brands' => $brands, 'units' => $units, 'vat_rates' => $vatRates, 'currency' => $currency]);
        }

        return Inertia::render('catalog/Products', [
            'products' => $products,
            'pagination' => $pagination,
            'filters' => $filters,
            'types' => $types,
            'categories' => $categories,
            'brands' => $brands,
            'units' => $units,
            'vatRates' => $vatRates,
            'currency' => $currency,
            'canManage' => Gate::allows('catalog.products.manage'),
        ]);
    }

    public function store(StoreProductRequest $request, ProductWriter $writer): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $attributes = $this->attributes($request);
        $warnings = $this->warnings($attributes, null);
        $this->quota->assertRoomForOne();
        $product = $this->write(fn (): Product => $writer->create($attributes, $this->actorId($request)));

        $product->load(['category', 'brand', 'barcodes']);
        $product->loadCount('variants');

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['product' => $this->serialize($product), 'warnings' => $warnings], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $this->message(__('catalog::products.created', ['name' => $product->name]), $warnings)]);

        return redirect()->route('catalog.products.index');
    }

    public function update(UpdateProductRequest $request, Product $product, ProductWriter $writer): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $attributes = $this->attributes($request);
        $warnings = $this->warnings($attributes, $product);
        $product = $this->write(fn (): Product => $writer->update($product, $attributes, $this->actorId($request)));

        $product->load(['category', 'brand', 'barcodes']);
        $product->loadCount('variants');

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['product' => $this->serialize($product), 'warnings' => $warnings]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $this->message(__('catalog::products.updated', ['name' => $product->name]), $warnings)]);

        return redirect()->route('catalog.products.index');
    }

    public function destroy(Request $request, Product $product, ProductArchiving $archiving): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $name = $product->name;

        $archiving->archive($product, $this->actorId($request));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['archived' => true, 'deleted' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.archived', ['name' => $name])]);

        return redirect()->route('catalog.products.index');
    }

    public function restore(Request $request, Product $product, ProductArchiving $archiving): RedirectResponse|JsonResponse
    {
        Gate::authorize('catalog.products.manage');

        $archiving->restore($product, $this->actorId($request));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['restored' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('catalog::products.restored', ['name' => $product->name])]);

        return redirect()->route('catalog.products.index', ['archived' => 1]);
    }

    /**
     * @return array{q: string, category_id: int|null, brand_id: int|null, type: string|null, active: bool|null, archived: bool}
     */
    private function filters(Request $request): array
    {
        $term = $request->query('q');
        $category = $request->integer('category_id');
        $brand = $request->integer('brand_id');
        $type = ProductType::tryFrom((string) $request->query('type'));
        $active = $request->boolean('archived') ? null : $request->query('active');

        return [
            'q' => is_string($term) ? mb_substr(trim($term), 0, 120) : '',
            'category_id' => $category > 0 ? $category : null,
            'brand_id' => $brand > 0 ? $brand : null,
            'type' => $type?->value,
            'active' => match ($active) {
                '1', 'true' => true,
                '0', 'false' => false,
                default => null,
            },
            'archived' => $request->boolean('archived'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(Product $product): array
    {
        $currency = $product->price_currency ?? $this->pricing->currencyCode();

        return [
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'type' => $product->type->value,
            'type_label' => $product->type->label(),
            'category_id' => $product->category_id,
            'category_name' => $product->category?->name,
            'brand_id' => $product->brand_id,
            'brand_name' => $product->brand?->name,
            'description' => $product->description,
            'active' => $product->active,
            'archived' => $product->trashed(),
            'image_version' => $product->image_version,
            'category_archived' => $product->category?->trashed() ?? false,
            'brand_archived' => $product->brand?->trashed() ?? false,
            'variants_count' => $product->variants_count,
            'unit' => $product->unit,
            'barcode' => $product->primaryBarcode(),
            'secondary_barcodes' => $product->secondaryBarcodes(),
            'sale_price_net' => $this->majorOrNull($product->sale_price_net, $currency),
            'sale_price_gross' => $this->majorOrNull($product->sale_price_gross, $currency),
            'purchase_price_net' => $this->majorOrNull($product->purchase_price_net, $currency),
            'price_currency' => $product->price_currency,
            'vat_rate_code' => $product->vat_rate_code,
            'updated_at' => $product->updated_at?->toIso8601String(),
        ];
    }

    private function majorOrNull(?int $minor, string $currency): ?string
    {
        return $minor === null ? null : $this->pricing->major($minor, $currency);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function unitOptions(): array
    {
        return array_map(
            static fn (ProductUnit $unit): array => ['value' => $unit->value, 'label' => $unit->label()],
            ProductUnit::cases(),
        );
    }

    /**
     * @return list<array{value: string, label: string, rate_basis_points: int, treatment: string}>
     */
    private function vatRateOptions(): array
    {
        $locale = app()->getLocale();

        return array_map(
            static fn (VatRateData $rate): array => [
                'value' => $rate->code,
                'label' => ($rate->rateBasisPoints / 100).'% — '.($locale === 'hu' ? $rate->nameHu : $rate->nameEn),
                'rate_basis_points' => $rate->rateBasisPoints,
                'treatment' => $rate->treatment->value,
            ],
            $this->pricing->rates(),
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return list<array{code: string, field: string}>
     */
    private function warnings(array $attributes, ?Product $existing): array
    {
        $warnings = [];

        foreach ($this->checks->check($attributes, $existing) as $issue) {
            if ($issue->warning) {
                $warnings[] = ['code' => $issue->code, 'field' => $issue->field];
            }
        }

        return $warnings;
    }

    /**
     * @param  list<array{code: string, field: string}>  $warnings
     */
    private function message(string $message, array $warnings): string
    {
        if ($warnings === []) {
            return $message;
        }

        return $message.' '.implode(' ', array_map(static fn (array $warning): string => __('catalog::products.issues.barcode_checksum'), $warnings));
    }

    /**
     * @param  callable(): Product  $write
     */
    private function write(callable $write): Product
    {
        try {
            return $write();
        } catch (ProductBarcodeConflict) {
            throw ValidationException::withMessages(['barcode' => __('catalog::products.issues.duplicate_barcode')]);
        }
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function typeOptions(): array
    {
        return array_map(
            static fn (ProductType $type): array => ['value' => $type->value, 'label' => $type->label()],
            ProductType::cases(),
        );
    }

    /**
     * @return array{sku: string, name: string, type: ProductType, category_id?: int|null, brand_id?: int|null, description?: string|null, active?: bool, unit?: string|null, barcode?: string|null, secondary_barcodes?: list<string>|null, sale_price_net?: string|null, sale_price_gross?: string|null, purchase_price_net?: string|null, vat_rate_code?: string|null}
     */
    private function attributes(StoreProductRequest|UpdateProductRequest $request): array
    {
        /** @var array{sku: string, name: string, type: string, category_id?: int|null, brand_id?: int|null, description?: string|null, active?: bool, unit?: string|null, barcode?: string|null, secondary_barcodes?: list<string>|null, sale_price_net?: string|null, sale_price_gross?: string|null, purchase_price_net?: string|null, vat_rate_code?: string|null} $validated */
        $validated = $request->validated();

        return [...$validated, 'type' => ProductType::from($validated['type'])];
    }

    private function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
