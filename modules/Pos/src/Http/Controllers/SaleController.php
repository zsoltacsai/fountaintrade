<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Customers\Contracts\CustomerData;
use FountainTrade\Customers\Contracts\CustomerDirectory;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\LocationData;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockQuantityOverflow;
use FountainTrade\Pos\Contracts\InvalidSale;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Contracts\SaleData;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\Pos\Contracts\SaleLineData;
use FountainTrade\Pos\Http\Requests\StoreSaleRequest;
use FountainTrade\Pos\Sales\Checkout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class SaleController
{
    public function __construct(
        private SaleDirectory $sales,
        private LocationDirectory $locations,
        private CustomerDirectory $customers,
        private TenantDirectory $tenants,
        private TenantContext $tenantContext,
        private Checkout $checkout,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('pos.sales.view');

        $locale = app()->getLocale();
        $currency = $this->currencyCode();
        $customerQuery = mb_substr(trim((string) $request->query('customer_q', '')), 0, 100);

        $locations = array_values(array_filter(
            $this->locations->all(),
            static fn (LocationData $location): bool => $location->active,
        ));
        usort($locations, static fn (LocationData $a, LocationData $b): int => [$a->name, $a->id] <=> [$b->name, $b->id]);

        $payload = [
            'currency' => $currency,
            'locations' => array_map(static fn (LocationData $location): array => [
                'id' => $location->id,
                'name' => $location->name,
                'code' => $location->code,
            ], $locations),
            'sales' => array_map(
                fn (SaleData $sale): array => $this->serializeSale($sale, $currency, $locale),
                $this->sales->recent(20),
            ),
            'customers' => $customerQuery === '' ? [] : array_map(
                static fn (CustomerData $customer): array => [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'email' => $customer->email,
                ],
                $this->customers->search($customerQuery, 20),
            ),
            'customer_query' => $customerQuery,
            'payment_methods' => self::paymentMethodOptions(),
            'vat_rates' => self::vatRateOptions(),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('pos/Index', [
            ...$payload,
            'canSell' => Gate::allows('pos.sales.sell'),
        ]);
    }

    public function store(StoreSaleRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('pos.sales.sell');

        /** @var array{location_id: int, customer_id?: int|null, payment_method: string, cash_received?: string|null, note?: string|null, lines: list<array{product_sku?: string|null, description?: string|null, quantity: string, unit_price: string, vat_rate_bp: int}>} $validated */
        $validated = $request->validated();

        try {
            $sale = $this->checkout->complete(
                locationId: (int) $validated['location_id'],
                customerId: isset($validated['customer_id']) ? (int) $validated['customer_id'] : null,
                paymentMethod: PaymentMethod::from($validated['payment_method']),
                cashReceived: $validated['cash_received'] ?? null,
                note: $validated['note'] ?? null,
                actorId: $this->actorId($request),
                lines: $validated['lines'],
            );
        } catch (InvalidSale $exception) {
            throw ValidationException::withMessages([
                $this->invalidSaleField($exception->reason) => $this->invalidSaleMessage($exception->reason),
            ]);
        } catch (InsufficientStock) {
            throw ValidationException::withMessages([
                'lines' => __('pos::pos.errors.insufficient_stock'),
            ]);
        } catch (InactiveLocation) {
            throw ValidationException::withMessages([
                'location_id' => __('pos::pos.errors.inactive_location'),
            ]);
        } catch (ProductNotInCatalog) {
            throw ValidationException::withMessages([
                'lines' => __('pos::pos.errors.unknown_product'),
            ]);
        } catch (InvalidStockMovement|StockQuantityOverflow) {
            throw ValidationException::withMessages([
                'lines' => __('pos::pos.errors.stock_rejected'),
            ]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json([
                'sale' => $this->serializeSale($sale, $sale->currencyCode, app()->getLocale()),
            ], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('pos::pos.sale_completed', ['id' => $sale->id])]);

        return redirect()->route('pos.index');
    }

    /**
     * @return array{id: int, location_id: int, customer_id: int|null, currency: string, payment_method: string, payment_method_label: string, net_total: int, vat_total: int, gross_total: int, paid_total: int, change_total: int, net_total_formatted: string, vat_total_formatted: string, gross_total_formatted: string, paid_total_formatted: string, change_total_formatted: string, note: string|null, completed_at: string, lines: list<array{id: int, product_id: int|null, description: string, quantity: string, unit_price_net: int, unit_price_net_formatted: string, vat_rate_bp: int, net_total: int, vat_total: int, gross_total: int, net_total_formatted: string, vat_total_formatted: string, gross_total_formatted: string}>}
     */
    private function serializeSale(SaleData $sale, string $currency, string $locale): array
    {
        $money = static fn (int $amount): string => Money::ofMinor($amount, $currency)->format($locale);

        return [
            'id' => $sale->id,
            'location_id' => $sale->locationId,
            'customer_id' => $sale->customerId,
            'currency' => $sale->currencyCode,
            'payment_method' => $sale->paymentMethod->value,
            'payment_method_label' => $sale->paymentMethod->label(),
            'net_total' => $sale->netTotal,
            'vat_total' => $sale->vatTotal,
            'gross_total' => $sale->grossTotal,
            'paid_total' => $sale->paidTotal,
            'change_total' => $sale->changeTotal,
            'net_total_formatted' => $money($sale->netTotal),
            'vat_total_formatted' => $money($sale->vatTotal),
            'gross_total_formatted' => $money($sale->grossTotal),
            'paid_total_formatted' => $money($sale->paidTotal),
            'change_total_formatted' => $money($sale->changeTotal),
            'note' => $sale->note,
            'completed_at' => $sale->completedAt->toIso8601String(),
            'lines' => array_map(static fn (SaleLineData $line): array => [
                'id' => $line->id,
                'product_id' => $line->productId,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_price_net' => $line->unitPriceNet,
                'unit_price_net_formatted' => Money::ofMinor($line->unitPriceNet, $sale->currencyCode)->format($locale),
                'vat_rate_bp' => $line->vatRateBasisPoints,
                'net_total' => $line->netTotal,
                'vat_total' => $line->vatTotal,
                'gross_total' => $line->grossTotal,
                'net_total_formatted' => Money::ofMinor($line->netTotal, $sale->currencyCode)->format($locale),
                'vat_total_formatted' => Money::ofMinor($line->vatTotal, $sale->currencyCode)->format($locale),
                'gross_total_formatted' => Money::ofMinor($line->grossTotal, $sale->currencyCode)->format($locale),
            ], $sale->lines),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private static function paymentMethodOptions(): array
    {
        return array_map(
            static fn (PaymentMethod $method): array => ['value' => $method->value, 'label' => $method->label()],
            PaymentMethod::cases(),
        );
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    private static function vatRateOptions(): array
    {
        return array_map(
            static fn (int $rate): array => ['value' => $rate, 'label' => intdiv($rate, 100).'%'],
            [2700, 1800, 500, 0],
        );
    }

    private function currencyCode(): string
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        return $tenant?->summary->currencyCode ?? 'HUF';
    }

    private function invalidSaleField(string $reason): string
    {
        return match ($reason) {
            'unknown_location', 'inactive_location' => 'location_id',
            'unknown_customer' => 'customer_id',
            'cash_short' => 'cash_received',
            'unknown_product', 'inactive_product', 'invalid_line', 'empty_lines' => 'lines',
            default => 'sale',
        };
    }

    private function invalidSaleMessage(string $reason): string
    {
        return match ($reason) {
            'empty_lines' => __('pos::pos.errors.empty_lines'),
            'unknown_tenant' => __('pos::pos.errors.unknown_tenant'),
            'unknown_location' => __('pos::pos.errors.unknown_location'),
            'inactive_location' => __('pos::pos.errors.inactive_location'),
            'unknown_customer' => __('pos::pos.errors.unknown_customer'),
            'unknown_product' => __('pos::pos.errors.unknown_product'),
            'inactive_product' => __('pos::pos.errors.inactive_product'),
            'invalid_line' => __('pos::pos.errors.invalid_line'),
            'cash_short' => __('pos::pos.errors.cash_short'),
            default => __('pos::pos.errors.stock_rejected'),
        };
    }

    private function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
