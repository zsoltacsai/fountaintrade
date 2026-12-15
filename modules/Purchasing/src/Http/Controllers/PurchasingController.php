<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http\Controllers;

use App\Models\User;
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
use FountainTrade\Purchasing\Contracts\SupplierData;
use FountainTrade\Purchasing\Contracts\SupplierDirectory;
use FountainTrade\Purchasing\Http\PurchaseErrors;
use FountainTrade\Purchasing\Http\ReceiptPresenter;
use FountainTrade\Purchasing\Http\Requests\StoreReceiptRequest;
use FountainTrade\Purchasing\Http\Requests\StoreSupplierRequest;
use FountainTrade\Purchasing\Http\Requests\UpdateSupplierRequest;
use FountainTrade\Purchasing\Models\Supplier;
use FountainTrade\Purchasing\Purchasing\ReceivePurchase;
use FountainTrade\Purchasing\Services\SupplierDeletion;
use FountainTrade\Purchasing\Services\SupplierWriter;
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
                static fn (PurchaseReceiptData $receipt): array => ReceiptPresenter::present($receipt, $locale),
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
            'canReverse' => Gate::allows('purchasing.receipts.reverse'),
        ]);
    }

    public function storeSupplier(StoreSupplierRequest $request, SupplierWriter $writer): RedirectResponse|JsonResponse
    {
        Gate::authorize('purchasing.manage');

        $supplier = $writer->create($this->supplierAttributes($request), $this->actorId($request));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['supplier' => $supplier->toData()], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('purchasing::purchasing.supplier_created', ['name' => $supplier->name])]);

        return redirect()->route('purchasing.index');
    }

    public function updateSupplier(UpdateSupplierRequest $request, Supplier $supplier, SupplierWriter $writer): RedirectResponse|JsonResponse
    {
        Gate::authorize('purchasing.manage');

        $supplier = $writer->update($supplier, $this->supplierAttributes($request), $this->actorId($request));

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['supplier' => $supplier->toData()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('purchasing::purchasing.supplier_updated', ['name' => $supplier->name])]);

        return redirect()->route('purchasing.index');
    }

    public function destroySupplier(Request $request, Supplier $supplier, SupplierDeletion $deletion): RedirectResponse|JsonResponse
    {
        Gate::authorize('purchasing.manage');

        $name = $supplier->name;

        try {
            $deletion->delete($supplier, $this->actorId($request));
        } catch (InvalidPurchase $exception) {
            if ($request->wantsJson() && ! $request->inertia()) {
                return response()->json(['message' => __('purchasing::purchasing.errors.supplier_has_open_orders'), 'reason' => $exception->reason], 409);
            }

            throw PurchaseErrors::toValidation($exception);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['deleted' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('purchasing::purchasing.supplier_deleted', ['name' => $name])]);

        return redirect()->route('purchasing.index');
    }

    public function storeReceipt(StoreReceiptRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('purchasing.manage');

        /** @var array{supplier_id?: int|null, location_id: int, note?: string|null, idempotency_key?: string|null, delivery_note_number?: string|null, delivery_note_override_reason?: string|null, lines: list<array{product_sku: string, quantity: string, unit_cost: string, vat_rate_bp: int}>} $validated */
        $validated = $request->validated();

        try {
            $outcome = $this->receive->complete(
                locationId: (int) $validated['location_id'],
                supplierId: isset($validated['supplier_id']) ? (int) $validated['supplier_id'] : null,
                note: $validated['note'] ?? null,
                actorId: $this->actorId($request),
                lines: $validated['lines'],
                idempotencyKey: $validated['idempotency_key'] ?? null,
                deliveryNoteNumber: $validated['delivery_note_number'] ?? null,
                deliveryNoteOverrideReason: $validated['delivery_note_override_reason'] ?? null,
            );
        } catch (InvalidPurchase $exception) {
            throw PurchaseErrors::toValidation($exception);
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
                'receipt' => ReceiptPresenter::present($outcome->receipt, app()->getLocale()),
                'replayed' => $outcome->replayed,
            ], $outcome->replayed ? 200 : 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('purchasing::purchasing.receipt_recorded', ['id' => $outcome->receipt->id])]);

        return redirect()->route('purchasing.index');
    }

    /**
     * @return array{name: string, tax_number?: string|null, email?: string|null, phone?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool}
     */
    private function supplierAttributes(StoreSupplierRequest|UpdateSupplierRequest $request): array
    {
        /** @var array{name: string, tax_number?: string|null, email?: string|null, phone?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool} $validated */
        $validated = $request->validated();

        return $validated;
    }

    private function currencyCode(): string
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        return $tenant?->summary->currencyCode ?? 'HUF';
    }

    private function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
