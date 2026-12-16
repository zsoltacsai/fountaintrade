<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use App\Models\User;
use FountainTrade\Cash\Contracts\CashOperationRejected;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockQuantityOverflow;
use FountainTrade\Pos\Contracts\InvalidSaleReturn;
use FountainTrade\Pos\Contracts\PaymentMethod;
use FountainTrade\Pos\Contracts\ReturnDirectory;
use FountainTrade\Pos\Contracts\SaleReturnData;
use FountainTrade\Pos\Http\Requests\StoreReturnRequest;
use FountainTrade\Pos\Http\Requests\StoreStornoRequest;
use FountainTrade\Pos\Returns\ProcessReturn;
use FountainTrade\Pos\Returns\ReturnSubmissionLedger;
use FountainTrade\Pos\Sales\SaleKeyConflict;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final readonly class ReturnController
{
    public function __construct(
        private ProcessReturn $returns,
        private ReturnSubmissionLedger $submissions,
        private ReturnDirectory $directory,
    ) {}

    public function store(StoreReturnRequest $request, int $sale): RedirectResponse|JsonResponse
    {
        Gate::authorize('pos.returns.manage');

        /** @var array{refund_method?: string|null, reason?: string|null, lines: list<array{sale_line_id: int, quantity: string}>} $validated */
        $validated = $request->validated();

        $refundMethod = isset($validated['refund_method'])
            ? PaymentMethod::from($validated['refund_method'])
            : null;

        $lines = array_map(static fn (array $line): array => [
            'sale_line_id' => (int) $line['sale_line_id'],
            'quantity' => (string) $line['quantity'],
        ], $validated['lines']);

        try {
            [$return, $replayed] = $this->once(
                $request,
                ['kind' => 'partial', 'sale' => $sale, 'refund_method' => $refundMethod?->value, 'reason' => $validated['reason'] ?? null, 'lines' => $lines],
                fn (): SaleReturnData => $this->returns->partial(
                    saleId: $sale,
                    lines: $lines,
                    refundMethod: $refundMethod,
                    reason: $validated['reason'] ?? null,
                    actorId: $this->actorId($request),
                ),
            );
        } catch (SaleKeyConflict) {
            throw ValidationException::withMessages(['sale' => __('pos::pos.returns.key_conflict')]);
        } catch (InvalidSaleReturn $exception) {
            if ($exception->reason === 'unknown_sale') {
                abort(404);
            }

            throw ValidationException::withMessages([
                $this->returnField($exception->reason) => $this->returnErrorMessage($exception->reason),
            ]);
        } catch (CashOperationRejected $exception) {
            throw ValidationException::withMessages([
                'refund' => $this->cashErrorMessage($exception->reason),
            ]);
        } catch (InactiveLocation|ProductNotInCatalog|InvalidStockMovement|StockQuantityOverflow) {
            throw ValidationException::withMessages([
                'lines' => __('pos::pos.errors.stock_rejected'),
            ]);
        }

        return $this->respond($request, $return, $sale, $replayed);
    }

    public function storno(StoreStornoRequest $request, int $sale): RedirectResponse|JsonResponse
    {
        Gate::authorize('pos.returns.manage');

        /** @var array{refund_method?: string|null, reason?: string|null} $validated */
        $validated = $request->validated();

        $refundMethod = isset($validated['refund_method'])
            ? PaymentMethod::from($validated['refund_method'])
            : null;

        try {
            [$return, $replayed] = $this->once(
                $request,
                ['kind' => 'storno', 'sale' => $sale, 'refund_method' => $refundMethod?->value, 'reason' => $validated['reason'] ?? null],
                fn (): SaleReturnData => $this->returns->storno(
                    saleId: $sale,
                    refundMethod: $refundMethod,
                    reason: $validated['reason'] ?? null,
                    actorId: $this->actorId($request),
                ),
            );
        } catch (SaleKeyConflict) {
            throw ValidationException::withMessages(['sale' => __('pos::pos.returns.key_conflict')]);
        } catch (InvalidSaleReturn $exception) {
            if ($exception->reason === 'unknown_sale') {
                abort(404);
            }

            throw ValidationException::withMessages([
                $this->returnField($exception->reason) => $this->returnErrorMessage($exception->reason),
            ]);
        } catch (CashOperationRejected $exception) {
            throw ValidationException::withMessages([
                'refund' => $this->cashErrorMessage($exception->reason),
            ]);
        } catch (InactiveLocation|ProductNotInCatalog|InvalidStockMovement|StockQuantityOverflow) {
            throw ValidationException::withMessages([
                'lines' => __('pos::pos.errors.stock_rejected'),
            ]);
        }

        return $this->respond($request, $return, $sale, $replayed);
    }

    /**
     * @param  array<string, mixed>  $fingerprint
     * @param  \Closure(): SaleReturnData  $perform
     * @return array{0: SaleReturnData, 1: bool}
     *
     * @throws SaleKeyConflict
     * @throws InvalidSaleReturn
     * @throws CashOperationRejected
     * @throws InactiveLocation
     * @throws InvalidStockMovement
     * @throws ProductNotInCatalog
     * @throws StockQuantityOverflow
     */
    private function once(Request $request, array $fingerprint, \Closure $perform): array
    {
        $key = $request->header(ReturnSubmissionLedger::HEADER);

        if ($key === null) {
            return [$perform(), false];
        }

        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $key) !== 1) {
            throw ValidationException::withMessages(['sale' => __('pos::pos.returns.invalid_key')]);
        }

        $recorded = null;
        $result = $this->submissions->run(
            $key,
            hash('sha256', json_encode(['user' => (string) $request->user()?->getAuthIdentifier(), ...$fingerprint], JSON_THROW_ON_ERROR)),
            function () use ($perform, &$recorded): int {
                $recorded = $perform();

                return $recorded->id;
            },
        );

        if (! $result['replayed']) {
            return [$recorded instanceof SaleReturnData ? $recorded : abort(404), false];
        }

        $existing = $this->directory->find($result['return_id']);

        return [$existing ?? abort(404), true];
    }

    private function respond(Request $request, SaleReturnData $return, int $sale, bool $replayed = false): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            $locale = app()->getLocale();
            $money = static fn (int $amount): string => Money::ofMinor($amount, $return->currencyCode)->format($locale);

            return response()->json([
                'return' => [
                    'id' => $return->id,
                    'receipt_number' => $return->receiptNumber,
                    'sale_id' => $return->saleId,
                    'type' => $return->type->value,
                    'refund_method' => $return->refundMethod->value,
                    'currency' => $return->currencyCode,
                    'net_total' => $return->netTotal,
                    'vat_total' => $return->vatTotal,
                    'gross_total' => $return->grossTotal,
                    'rounding_total' => $return->roundingTotal,
                    'gross_total_formatted' => $money($return->grossTotal),
                    'rounding_total_formatted' => $money($return->roundingTotal),
                    'reason' => $return->reason,
                    'returned_at' => $return->returnedAt->toIso8601String(),
                    'lines' => array_map(static fn ($line): array => [
                        'id' => $line->id,
                        'sale_line_id' => $line->saleLineId,
                        'product_id' => $line->productId,
                        'description' => $line->description,
                        'quantity' => $line->quantity,
                        'vat_rate_bp' => $line->vatRateBasisPoints,
                        'vat_rate_code' => $line->vatRateCode,
                        'vat_treatment' => $line->vatTreatment?->value,
                        'net_total' => $line->netTotal,
                        'vat_total' => $line->vatTotal,
                        'gross_total' => $line->grossTotal,
                    ], $return->lines),
                ],
            ], $replayed ? 200 : 201, $replayed ? ['Idempotent-Replayed' => 'true'] : []);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('pos::pos.returns.completed', ['id' => $return->receiptNumber ?? $return->id]),
        ]);

        return redirect()->route('pos.sales.show', ['sale' => $sale]);
    }

    private function returnField(string $reason): string
    {
        return match ($reason) {
            'already_fully_returned', 'day_closed' => 'sale',
            default => 'lines',
        };
    }

    private function returnErrorMessage(string $reason): string
    {
        return match ($reason) {
            'empty_lines' => __('pos::pos.errors.return_empty_lines'),
            'unknown_sale_line' => __('pos::pos.errors.unknown_sale_line'),
            'duplicate_sale_line' => __('pos::pos.errors.duplicate_sale_line'),
            'invalid_quantity' => __('pos::pos.errors.invalid_return_quantity'),
            'quantity_exceeds_remaining' => __('pos::pos.errors.quantity_exceeds_remaining'),
            'already_fully_returned' => __('pos::pos.errors.already_fully_returned'),
            'day_closed' => __('pos::pos.errors.day_closed'),
            default => __('pos::pos.errors.return_rejected'),
        };
    }

    private function cashErrorMessage(string $reason): string
    {
        return match ($reason) {
            'insufficient_cash' => __('pos::pos.errors.insufficient_cash'),
            'no_open_session', 'session_closed' => __('pos::pos.errors.no_open_cash_session'),
            default => __('pos::pos.errors.cash_refund_rejected'),
        };
    }

    private function actorId(Request $request): ?int
    {
        $actor = $request->user();

        return $actor instanceof User ? $actor->id : null;
    }
}
