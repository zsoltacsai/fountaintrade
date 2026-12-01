<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\LocationData;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockQuantityOverflow;
use FountainTrade\Purchasing\Contracts\InvalidPurchase;
use FountainTrade\Purchasing\Contracts\PurchaseReceiptData;
use FountainTrade\Purchasing\Contracts\PurchaseReceiptDirectory;
use FountainTrade\Purchasing\Contracts\PurchaseReceiptLineData;
use FountainTrade\Purchasing\Contracts\SupplierData;
use FountainTrade\Purchasing\Contracts\SupplierDirectory;
use FountainTrade\Purchasing\Events\SupplierCreated;
use FountainTrade\Purchasing\Events\SupplierDeleted;
use FountainTrade\Purchasing\Events\SupplierUpdated;
use FountainTrade\Purchasing\Http\Requests\StoreReceiptRequest;
use FountainTrade\Purchasing\Http\Requests\StoreSupplierRequest;
use FountainTrade\Purchasing\Http\Requests\UpdateSupplierRequest;
use FountainTrade\Purchasing\Models\Supplier;
use FountainTrade\Purchasing\Purchasing\ReceivePurchase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class PurchasingController
{
    public function __construct(
        private SupplierDirectory $suppliers,
        private PurchaseReceiptDirectory $receipts,
        private LocationDirectory $locations,
        private TenantContext $tenantContext,
        private TenantDirectory $tenants,
        private ReceivePurchase $receive,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('purchasing.view');

        $locale = app()->getLocale();
        $currency = $this->currencyCode();
        $suppliers = $this->suppliers->all();
        $locations = array_values(array_filter(
            $this->locations->all(),
            static fn (LocationData $location): bool => $location->active,
        ));

        $payload = [
            'currency' => $currency,
            'suppliers' => array_map(static fn (SupplierData $supplier): array => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'tax_number' => $supplier->taxNumber,
                'email' => $supplier->email,
                'phone' => $supplier->phone,
                'country_code' => $supplier->countryCode,
                'postal_code' => $supplier->postalCode,
                'city' => $supplier->city,
                'address_line' => $supplier->addressLine,
                'notes' => $supplier->notes,
                'active' => $supplier->active,
            ], $suppliers),
            'receipts' => array_map(
                fn (PurchaseReceiptData $receipt): array => $this->serializeReceipt($receipt, $locale),
                $this->receipts->recent(20),
            ),
            'locations' => array_map(static fn (LocationData $location): array => [
                'id' => $location->id,
                'name' => $location->name,
                'code' => $location->code,
            ], $locations),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('purchasing/Index', [
            ...$payload,
            'canManage' => Gate::allows('purchasing.manage'),
        ]);
    }

    public function storeSupplier(StoreSupplierRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('purchasing.manage');

        /** @var array{name: string, tax_number?: string|null, email?: string|null, phone?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool} $validated */
        $validated = $request->validated();

        $supplier = Supplier::query()->create([
            'name' => $validated['name'],
            'tax_number' => $validated['tax_number'] ?? null,
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'country_code' => $validated['country_code'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'city' => $validated['city'] ?? null,
            'address_line' => $validated['address_line'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'active' => $validated['active'] ?? true,
        ]);

        event(new SupplierCreated(
            tenantId: $this->tenantId(),
            supplierId: $supplier->id,
            name: $supplier->name,
            actorId: $this->actorId($request),
            occurredAt: now()->toImmutable(),
        ));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['supplier' => $supplier->toData()], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('purchasing::purchasing.supplier_created', ['name' => $supplier->name])]);

        return redirect()->route('purchasing.index');
    }

    public function updateSupplier(UpdateSupplierRequest $request, Supplier $supplier): RedirectResponse|JsonResponse
    {
        Gate::authorize('purchasing.manage');

        /** @var array{name: string, tax_number?: string|null, email?: string|null, phone?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool} $validated */
        $validated = $request->validated();

        $supplier->fill([
            'name' => $validated['name'],
            'tax_number' => $validated['tax_number'] ?? null,
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'country_code' => $validated['country_code'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'city' => $validated['city'] ?? null,
            'address_line' => $validated['address_line'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        if (array_key_exists('active', $validated)) {
            $supplier->active = $validated['active'];
        }

        $supplier->save();

        event(new SupplierUpdated(
            tenantId: $this->tenantId(),
            supplierId: $supplier->id,
            name: $supplier->name,
            actorId: $this->actorId($request),
            occurredAt: now()->toImmutable(),
        ));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['supplier' => $supplier->toData()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('purchasing::purchasing.supplier_updated', ['name' => $supplier->name])]);

        return redirect()->route('purchasing.index');
    }

    public function destroySupplier(Request $request, Supplier $supplier): RedirectResponse|JsonResponse
    {
        Gate::authorize('purchasing.manage');

        $name = $supplier->name;
        $supplierId = $supplier->id;
        $supplier->delete();

        event(new SupplierDeleted(
            tenantId: $this->tenantId(),
            supplierId: $supplierId,
            name: $name,
            actorId: $this->actorId($request),
            occurredAt: now()->toImmutable(),
        ));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['deleted' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('purchasing::purchasing.supplier_deleted', ['name' => $name])]);

        return redirect()->route('purchasing.index');
    }

    public function storeReceipt(StoreReceiptRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('purchasing.manage');

        /** @var array{supplier_id?: int|null, location_id: int, note?: string|null, lines: list<array{product_sku: string, quantity: string, unit_cost: string, vat_rate_bp: int}>} $validated */
        $validated = $request->validated();

        try {
            $receipt = $this->receive->complete(
                locationId: (int) $validated['location_id'],
                supplierId: isset($validated['supplier_id']) ? (int) $validated['supplier_id'] : null,
                note: $validated['note'] ?? null,
                actorId: $this->actorId($request),
                lines: $validated['lines'],
            );
        } catch (InvalidPurchase $exception) {
            throw ValidationException::withMessages([
                $this->errorField($exception->reason) => $this->errorMessage($exception->reason),
            ]);
        } catch (InactiveLocation) {
            throw ValidationException::withMessages([
                'location_id' => __('purchasing::purchasing.errors.inactive_location'),
            ]);
        } catch (ProductNotInCatalog) {
            throw ValidationException::withMessages([
                'lines' => __('purchasing::purchasing.errors.unknown_product'),
            ]);
        } catch (InvalidStockMovement|StockQuantityOverflow) {
            throw ValidationException::withMessages([
                'lines' => __('purchasing::purchasing.errors.stock_rejected'),
            ]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json([
                'receipt' => $this->serializeReceipt($receipt, app()->getLocale()),
            ], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('purchasing::purchasing.receipt_recorded', ['id' => $receipt->id])]);

        return redirect()->route('purchasing.index');
    }

    /**
     * @return array{id: int, supplier_id: int|null, supplier_name: string|null, location_id: int, currency: string, net_total: int, vat_total: int, gross_total: int, net_total_formatted: string, vat_total_formatted: string, gross_total_formatted: string, note: string|null, received_at: string, lines: list<array{id: int, product_id: int, description: string, quantity: string, unit_cost_net: int, unit_cost_net_formatted: string, vat_rate_bp: int, net_total: int, vat_total: int, gross_total: int, net_total_formatted: string, vat_total_formatted: string, gross_total_formatted: string}>}
     */
    private function serializeReceipt(PurchaseReceiptData $receipt, string $locale): array
    {
        $money = static fn (int $amount): string => Money::ofMinor($amount, $receipt->currencyCode)->format($locale);

        return [
            'id' => $receipt->id,
            'supplier_id' => $receipt->supplierId,
            'supplier_name' => $receipt->supplierName,
            'location_id' => $receipt->locationId,
            'currency' => $receipt->currencyCode,
            'net_total' => $receipt->netTotal,
            'vat_total' => $receipt->vatTotal,
            'gross_total' => $receipt->grossTotal,
            'net_total_formatted' => $money($receipt->netTotal),
            'vat_total_formatted' => $money($receipt->vatTotal),
            'gross_total_formatted' => $money($receipt->grossTotal),
            'note' => $receipt->note,
            'received_at' => $receipt->receivedAt->toIso8601String(),
            'lines' => array_map(static fn (PurchaseReceiptLineData $line): array => [
                'id' => $line->id,
                'product_id' => $line->productId,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_cost_net' => $line->unitCostNet,
                'unit_cost_net_formatted' => Money::ofMinor($line->unitCostNet, $receipt->currencyCode)->format($locale),
                'vat_rate_bp' => $line->vatRateBasisPoints,
                'net_total' => $line->netTotal,
                'vat_total' => $line->vatTotal,
                'gross_total' => $line->grossTotal,
                'net_total_formatted' => Money::ofMinor($line->netTotal, $receipt->currencyCode)->format($locale),
                'vat_total_formatted' => Money::ofMinor($line->vatTotal, $receipt->currencyCode)->format($locale),
                'gross_total_formatted' => Money::ofMinor($line->grossTotal, $receipt->currencyCode)->format($locale),
            ], $receipt->lines),
        ];
    }

    private function currencyCode(): string
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        return $tenant?->summary->currencyCode ?? 'HUF';
    }

    private function errorField(string $reason): string
    {
        return match ($reason) {
            'unknown_supplier' => 'supplier_id',
            'unknown_location', 'inactive_location' => 'location_id',
            'unknown_product', 'inactive_product', 'empty_lines', 'invalid_line' => 'lines',
            default => 'purchase',
        };
    }

    private function errorMessage(string $reason): string
    {
        return match ($reason) {
            'unknown_supplier' => __('purchasing::purchasing.errors.unknown_supplier'),
            'unknown_location' => __('purchasing::purchasing.errors.unknown_location'),
            'inactive_location' => __('purchasing::purchasing.errors.inactive_location'),
            'unknown_product' => __('purchasing::purchasing.errors.unknown_product'),
            'inactive_product' => __('purchasing::purchasing.errors.inactive_product'),
            'empty_lines' => __('purchasing::purchasing.errors.empty_lines'),
            'invalid_line' => __('purchasing::purchasing.errors.invalid_line'),
            default => __('purchasing::purchasing.errors.unknown_tenant'),
        };
    }

    private function tenantId(): int
    {
        return (int) ($this->tenantContext->currentTenantId() ?? 0);
    }

    private function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
