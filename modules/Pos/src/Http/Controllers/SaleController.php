<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\I18n\IntlFormatter;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateNotFound;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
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
use FountainTrade\Pos\Contracts\ReturnDirectory;
use FountainTrade\Pos\Contracts\SaleData;
use FountainTrade\Pos\Contracts\SaleDirectory;
use FountainTrade\Pos\Contracts\SaleLineData;
use FountainTrade\Pos\Contracts\SaleReturnData;
use FountainTrade\Pos\Http\Requests\StoreSaleRequest;
use FountainTrade\Pos\Receipts\ReceiptEmailer;
use FountainTrade\Pos\Receipts\ReceiptService;
use FountainTrade\Pos\Returns\QuantityMillis;
use FountainTrade\Pos\Sales\Checkout;
use FountainTrade\Pos\Sales\CustomerSearchGate;
use FountainTrade\Pos\Sales\SaleKeyConflict;
use FountainTrade\Pos\Sales\SaleRequestFingerprint;
use FountainTrade\Pos\Sales\SaleSubmissionLedger;
use FountainTrade\Pos\Sales\TillGate;
use FountainTrade\Pos\Settings\PosSettings;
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
        private ReturnDirectory $returns,
        private LocationDirectory $locations,
        private CustomerDirectory $customers,
        private TenantDirectory $tenants,
        private TenantContext $tenantContext,
        private Checkout $checkout,
        private ReceiptService $receipts,
        private VatRateResolver $vatRates,
        private IntlFormatter $intl,
        private TenantTimezone $timezones,
        private PosSettings $settings,
        private FeatureFlags $features,
        private TillGate $till,
        private SaleSubmissionLedger $submissions,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('pos.sales.view');

        $locale = app()->getLocale();
        $timezone = $this->timezones->current();
        $currency = $this->currencyCode();
        $customerSearchEnabled = $this->features->active(CustomerSearchGate::FLAG);
        $customerQuery = $customerSearchEnabled ? '' : mb_substr(trim((string) $request->query('customer_q', '')), 0, 100);

        $locations = array_values(array_filter(
            $this->locations->all(),
            static fn (LocationData $location): bool => $location->active,
        ));
        usort($locations, static fn (LocationData $a, LocationData $b): int => [$a->name, $a->id] <=> [$b->name, $b->id]);

        $recentSales = $this->sales->recent(20);

        $payload = [
            'currency' => $currency,
            'locations' => array_map(static fn (LocationData $location): array => [
                'id' => $location->id,
                'name' => $location->name,
                'code' => $location->code,
            ], $locations),
            'sales' => array_map(
                fn (SaleData $sale): array => $this->serializeSale(
                    $sale,
                    $this->returns->forSale($sale->id),
                    $locale,
                    $timezone,
                ),
                $recentSales,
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
            'vat_rates' => $this->vatRateOptions(),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('pos/Index', [
            ...$payload,
            'canSell' => Gate::allows('pos.sales.sell'),
            'canManageReturns' => Gate::allows('pos.returns.manage'),
            'canViewClosings' => Gate::allows('pos.closings.view'),
            'canUseManualLines' => Gate::allows('pos.sales.manual-line') && (! $this->settings->enabled(PosSettings::MANUAL_LINE_REQUIRES_APPROVAL) || Gate::allows('pos.sales.approve-manual-line')),
            'manualLineRequiresApproval' => $this->settings->enabled(PosSettings::MANUAL_LINE_REQUIRES_APPROVAL),
            'barcodeSaleEnabled' => $this->till->enabled(),
            'customerSearchEnabled' => $customerSearchEnabled,
            'saleSoundEnabled' => $this->features->active('pos.sale-sound') && $this->settings->enabled(PosSettings::SALE_SOUND),
            'canManageSettings' => Gate::allows('pos.settings.manage'),
            'documentKind' => $this->settings->documentKind()->value,
        ]);
    }

    public function show(Request $request, int $sale): InertiaResponse|JsonResponse
    {
        Gate::authorize('pos.sales.view');

        $saleData = $this->sales->find($sale);

        if ($saleData === null) {
            abort(404);
        }

        $locale = app()->getLocale();
        $timezone = $this->timezones->current();
        $saleReturns = $this->returns->forSale($saleData->id);
        $location = $this->locations->find($saleData->locationId);

        $payload = [
            'sale' => $this->serializeSale($saleData, $saleReturns, $locale, $timezone),
            'location' => [
                'id' => $saleData->locationId,
                'name' => $location === null ? '#'.$saleData->locationId : $location->name,
                'code' => $location === null ? '' : $location->code,
            ],
            'returns' => array_map(
                fn (SaleReturnData $return): array => $this->serializeReturn($return, $locale, $timezone),
                $saleReturns,
            ),
            'payment_methods' => self::paymentMethodOptions(),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('pos/Show', [
            ...$payload,
            'canManageReturns' => Gate::allows('pos.returns.manage'),
            'receiptEmailEnabled' => $this->features->active(ReceiptEmailer::FLAG),
            'documentKind' => $this->settings->documentKind()->value,
        ]);
    }

    public function store(StoreSaleRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('pos.sales.sell');

        /** @var array{location_id: int, customer_id?: int|null, payment_method: string, cash_received?: string|null, note?: string|null, lines: list<array{product_sku?: string|null, description?: string|null, quantity: string, unit_price: string, vat_rate_code: string, price_basis?: string|null}>} $validated */
        $validated = $request->validated();

        $this->authorizeManualLines($validated['lines']);

        $catalogPricing = $this->till->enabled();
        $allowManualPrices = $this->canSetManualPrices();
        $key = $this->saleKey($request);
        $replayed = false;

        try {
            if ($key === null) {
                $sale = $this->complete($request, $validated, $catalogPricing, $allowManualPrices);
            } else {
                $recorded = null;
                $result = $this->submissions->run(
                    $key,
                    $this->requestHash($request, $validated),
                    function () use ($request, $validated, $catalogPricing, $allowManualPrices, &$recorded): int {
                        $recorded = $this->complete($request, $validated, $catalogPricing, $allowManualPrices);

                        return $recorded->id;
                    },
                );
                $replayed = $result['replayed'];
                $sale = $replayed ? $this->sales->find($result['sale_id']) : $recorded;

                if ($sale === null) {
                    abort(404);
                }
            }
        } catch (SaleKeyConflict) {
            throw ValidationException::withMessages(['sale' => __('pos::pos.till.errors.key_conflict')]);
        } catch (InvalidSale $exception) {
            throw ValidationException::withMessages([
                $this->invalidSaleField($exception->reason) => $this->invalidSaleMessage($exception->reason),
            ]);
        } catch (VatRateNotFound) {
            throw ValidationException::withMessages([
                'lines' => __('pos::pos.errors.invalid_line'),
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
            $receipt = $this->receipts->forSale($sale->id);

            return response()->json([
                'sale' => $this->serializeSale($sale, [], app()->getLocale(), $this->timezones->current()),
                'receipt' => $receipt === null ? null : [
                    'token' => $receipt->receiptToken,
                    'url' => $receipt->receiptUrl,
                ],
            ], $replayed ? 200 : 201, $replayed ? ['Idempotent-Replayed' => 'true'] : []);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('pos::pos.sale_completed', ['id' => $sale->receiptNumber ?? $sale->id])]);
        Inertia::flash('receipt_sale_id', $sale->id);

        return redirect()->route('pos.index');
    }

    /**
     * @param  array{location_id: int, customer_id?: int|null, payment_method: string, cash_received?: string|null, note?: string|null, lines: list<array{product_sku?: string|null, description?: string|null, quantity: string, unit_price: string, vat_rate_code: string, price_basis?: string|null}>}  $validated
     */
    private function complete(StoreSaleRequest $request, array $validated, bool $catalogPricing, bool $allowManualPrices): SaleData
    {
        return $this->checkout->complete(
            locationId: (int) $validated['location_id'],
            customerId: isset($validated['customer_id']) ? (int) $validated['customer_id'] : null,
            paymentMethod: PaymentMethod::from($validated['payment_method']),
            cashReceived: $validated['cash_received'] ?? null,
            note: $validated['note'] ?? null,
            actorId: $this->actorId($request),
            lines: $validated['lines'],
            catalogPricing: $catalogPricing,
            allowManualPrices: $allowManualPrices,
        );
    }

    private function canSetManualPrices(): bool
    {
        return Gate::allows('pos.sales.manual-line')
            && (! $this->settings->enabled(PosSettings::MANUAL_LINE_REQUIRES_APPROVAL) || Gate::allows('pos.sales.approve-manual-line'));
    }

    private function saleKey(Request $request): ?string
    {
        $key = $request->header(SaleSubmissionLedger::HEADER);

        if ($key === null) {
            return null;
        }

        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $key) !== 1) {
            throw ValidationException::withMessages(['sale' => __('pos::pos.till.errors.invalid_key')]);
        }

        return strtolower($key);
    }

    /**
     * @param  array{location_id: int, customer_id?: int|null, payment_method: string, cash_received?: string|null, note?: string|null, lines: list<array{product_sku?: string|null, description?: string|null, quantity: string, unit_price: string, vat_rate_code: string, price_basis?: string|null}>}  $validated
     */
    private function requestHash(Request $request, array $validated): string
    {
        $user = $request->user();

        return SaleRequestFingerprint::of($user === null ? 0 : $user->getAuthIdentifier(), $validated);
    }

    /**
     * @param  list<SaleReturnData>  $returns
     * @return array<string, mixed>
     */
    private function serializeSale(SaleData $sale, array $returns, string $locale, string $timezone): array
    {
        $money = static fn (int $amount): string => Money::ofMinor($amount, $sale->currencyCode)->format($locale);

        $returnedQtyByLine = [];
        $returnedGross = 0;

        foreach ($returns as $return) {
            $returnedGross += $return->grossTotal;

            foreach ($return->lines as $returnLine) {
                $returnedQtyByLine[$returnLine->saleLineId] = ($returnedQtyByLine[$returnLine->saleLineId] ?? 0)
                    + QuantityMillis::toMillis($returnLine->quantity);
            }
        }

        $totalRemainingMillis = 0;

        $serializedLines = array_map(static function (SaleLineData $line) use ($sale, $locale, $returnedQtyByLine, &$totalRemainingMillis): array {
            $origMillis = QuantityMillis::toMillis($line->quantity);
            $returnedMillis = $returnedQtyByLine[$line->id] ?? 0;
            $remainingMillis = max(0, $origMillis - $returnedMillis);
            $totalRemainingMillis += $remainingMillis;

            return [
                'id' => $line->id,
                'product_id' => $line->productId,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'returned_quantity' => QuantityMillis::fromMillis($returnedMillis),
                'remaining_quantity' => QuantityMillis::fromMillis($remainingMillis),
                'unit_price_net' => $line->unitPriceNet,
                'unit_price_net_formatted' => Money::ofMinor($line->unitPriceNet, $sale->currencyCode)->format($locale),
                'vat_rate_bp' => $line->vatRateBasisPoints,
                'vat_rate_code' => $line->vatRateCode,
                'vat_treatment' => $line->vatTreatment?->value,
                'net_total' => $line->netTotal,
                'vat_total' => $line->vatTotal,
                'gross_total' => $line->grossTotal,
                'net_total_formatted' => Money::ofMinor($line->netTotal, $sale->currencyCode)->format($locale),
                'vat_total_formatted' => Money::ofMinor($line->vatTotal, $sale->currencyCode)->format($locale),
                'gross_total_formatted' => Money::ofMinor($line->grossTotal, $sale->currencyCode)->format($locale),
            ];
        }, $sale->lines);

        return [
            'id' => $sale->id,
            'receipt_number' => $sale->receiptNumber,
            'location_id' => $sale->locationId,
            'customer_id' => $sale->customerId,
            'currency' => $sale->currencyCode,
            'payment_method' => $sale->paymentMethod->value,
            'payment_method_label' => $sale->paymentMethod->label(),
            'net_total' => $sale->netTotal,
            'vat_total' => $sale->vatTotal,
            'gross_total' => $sale->grossTotal,
            'rounding_total' => $sale->roundingTotal,
            'payable_total' => $sale->grossTotal + $sale->roundingTotal,
            'paid_total' => $sale->paidTotal,
            'change_total' => $sale->changeTotal,
            'net_total_formatted' => $money($sale->netTotal),
            'vat_total_formatted' => $money($sale->vatTotal),
            'gross_total_formatted' => $money($sale->grossTotal),
            'rounding_total_formatted' => $money($sale->roundingTotal),
            'payable_total_formatted' => $money($sale->grossTotal + $sale->roundingTotal),
            'paid_total_formatted' => $money($sale->paidTotal),
            'change_total_formatted' => $money($sale->changeTotal),
            'returned_gross_total' => $returnedGross,
            'returned_gross_total_formatted' => $money($returnedGross),
            'has_returns' => $returns !== [],
            'is_fully_returned' => $totalRemainingMillis === 0,
            'note' => $sale->note,
            'completed_at' => $sale->completedAt->toIso8601String(),
            'completed_at_formatted' => $this->intl->formatDateTime($sale->completedAt, $locale, $timezone),
            'lines' => $serializedLines,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeReturn(SaleReturnData $return, string $locale, string $timezone): array
    {
        $money = static fn (int $amount): string => Money::ofMinor($amount, $return->currencyCode)->format($locale);

        return [
            'id' => $return->id,
            'receipt_number' => $return->receiptNumber,
            'sale_id' => $return->saleId,
            'type' => $return->type->value,
            'type_label' => $return->type->label(),
            'refund_method' => $return->refundMethod->value,
            'refund_method_label' => $return->refundMethod->label(),
            'net_total' => $return->netTotal,
            'vat_total' => $return->vatTotal,
            'gross_total' => $return->grossTotal,
            'rounding_total' => $return->roundingTotal,
            'net_total_formatted' => $money($return->netTotal),
            'vat_total_formatted' => $money($return->vatTotal),
            'gross_total_formatted' => $money($return->grossTotal),
            'rounding_total_formatted' => $money($return->roundingTotal),
            'reason' => $return->reason,
            'returned_at' => $return->returnedAt->toIso8601String(),
            'returned_at_formatted' => $this->intl->formatDateTime($return->returnedAt, $locale, $timezone),
            'lines' => array_map(static fn ($line): array => [
                'id' => $line->id,
                'sale_line_id' => $line->saleLineId,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'vat_rate_bp' => $line->vatRateBasisPoints,
                'vat_rate_code' => $line->vatRateCode,
                'vat_treatment' => $line->vatTreatment?->value,
                'net_total' => $line->netTotal,
                'vat_total' => $line->vatTotal,
                'gross_total' => $line->grossTotal,
                'gross_total_formatted' => Money::ofMinor($line->grossTotal, $return->currencyCode)->format($locale),
            ], $return->lines),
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
     * @return list<array{value: string, rate_basis_points: int, treatment: string, label: string}>
     */
    private function vatRateOptions(): array
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        if ($tenant === null) {
            return [];
        }

        $locale = app()->getLocale();

        return array_map(
            static fn (VatRateData $rate): array => [
                'value' => $rate->code,
                'rate_basis_points' => $rate->rateBasisPoints,
                'treatment' => $rate->treatment->value,
                'label' => ($rate->rateBasisPoints / 100).'% — '.($locale === 'hu' ? $rate->nameHu : $rate->nameEn),
            ],
            $this->vatRates->forCountry($tenant->summary->countryCode),
        );
    }

    private function currencyCode(): string
    {
        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $tenant = $tenantId > 0 ? $this->tenants->find($tenantId) : null;

        return $tenant?->summary->currencyCode ?? 'HUF';
    }

    /**
     * @param  list<array{product_sku?: string|null}>  $lines
     */
    private function authorizeManualLines(array $lines): void
    {
        $hasManualLine = false;

        foreach ($lines as $line) {
            if (trim((string) ($line['product_sku'] ?? '')) === '') {
                $hasManualLine = true;

                break;
            }
        }

        if (! $hasManualLine) {
            return;
        }

        Gate::authorize('pos.sales.manual-line');

        if ($this->settings->enabled(PosSettings::MANUAL_LINE_REQUIRES_APPROVAL)) {
            Gate::authorize('pos.sales.approve-manual-line');
        }
    }

    private function invalidSaleField(string $reason): string
    {
        return match ($reason) {
            'unknown_location', 'inactive_location' => 'location_id',
            'unknown_customer' => 'customer_id',
            'cash_short' => 'cash_received',
            'cash_session_required' => 'payment_method',
            'unknown_product', 'inactive_product', 'invalid_line', 'empty_lines', 'price_mismatch', 'manual_price_forbidden', 'amount_out_of_range' => 'lines',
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
            'price_mismatch' => __('pos::pos.errors.price_mismatch'),
            'manual_price_forbidden' => __('pos::pos.errors.manual_price_forbidden'),
            'cash_session_required' => __('pos::pos.errors.cash_session_required'),
            'day_closed' => __('pos::pos.errors.day_closed'),
            'amount_out_of_range' => __('pos::pos.errors.amount_out_of_range'),
            default => __('pos::pos.errors.stock_rejected'),
        };
    }

    private function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
