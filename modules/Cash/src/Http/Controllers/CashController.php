<?php

declare(strict_types=1);

namespace FountainTrade\Cash\Http\Controllers;

use App\Models\User;
use FountainTrade\Cash\Contracts\CashBook;
use FountainTrade\Cash\Contracts\CashMovementData;
use FountainTrade\Cash\Contracts\CashMovementType;
use FountainTrade\Cash\Contracts\CashOperationRejected;
use FountainTrade\Cash\Contracts\CashRegisterData;
use FountainTrade\Cash\Contracts\CashSessionData;
use FountainTrade\Cash\Http\Requests\CloseSessionRequest;
use FountainTrade\Cash\Http\Requests\OpenSessionRequest;
use FountainTrade\Cash\Http\Requests\StoreCashMovementRequest;
use FountainTrade\Cash\Http\Requests\StoreRegisterRequest;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Inventory\Contracts\LocationData;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class CashController
{
    public function __construct(
        private CashBook $cash,
        private LocationDirectory $locations,
        private TenantDirectory $tenants,
        private TenantContext $tenantContext,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('cash-management.view');

        $locale = app()->getLocale();
        $registers = $this->cash->registers();
        $currency = $this->currencyCode();
        $registerNames = [];
        $currencies = [];

        foreach ($registers as $register) {
            $registerNames[$register->id] = $register->name;
            $currencies[$register->id] = $register->currencyCode;
        }

        $currents = [];

        foreach ($registers as $register) {
            $currents[$register->id] = $this->cash->current($register->id);
        }

        $sessions = $this->cash->sessions(20);
        $movements = $this->cash->movements(null, 20);

        $payload = [
            'currency' => $currency,
            'registers' => array_map(function (CashRegisterData $register) use ($locale, $currents): array {
                $current = $currents[$register->id];

                return [
                    'id' => $register->id,
                    'name' => $register->name,
                    'location_id' => $register->locationId,
                    'currency' => $register->currencyCode,
                    'active' => $register->active,
                    'current_session' => $current === null ? null : [
                        'id' => $current->id,
                        'opened_at' => $current->openedAt->toIso8601String(),
                        'opening_float_formatted' => $this->format($current->openingFloat, $register->currencyCode, $locale),
                        'expected_cash_formatted' => $this->format($current->expectedCash, $register->currencyCode, $locale),
                    ],
                ];
            }, $registers),
            'sessions' => array_map(function (CashSessionData $session) use ($registerNames, $currencies, $locale): array {
                $currencyCode = $currencies[$session->registerId] ?? 'HUF';

                return [
                    'id' => $session->id,
                    'register_id' => $session->registerId,
                    'register_name' => $registerNames[$session->registerId] ?? '#'.$session->registerId,
                    'status' => $session->status->value,
                    'status_label' => $session->status->label(),
                    'opening_float_formatted' => $this->format($session->openingFloat, $currencyCode, $locale),
                    'expected_cash_formatted' => $this->format($session->expectedCash, $currencyCode, $locale),
                    'counted_cash_formatted' => $session->countedCash === null ? null : $this->format($session->countedCash, $currencyCode, $locale),
                    'difference_formatted' => $session->difference === null ? null : $this->format($session->difference, $currencyCode, $locale),
                    'opened_at' => $session->openedAt->toIso8601String(),
                    'closed_at' => $session->closedAt?->toIso8601String(),
                ];
            }, $sessions),
            'movements' => array_map(static fn (CashMovementData $movement): array => [
                'id' => $movement->id,
                'session_id' => $movement->sessionId,
                'type' => $movement->type->value,
                'type_label' => $movement->type->label(),
                'amount_formatted' => Money::ofMinor($movement->amount, $movement->currencyCode)->format($locale),
                'reference' => $movement->reference,
                'note' => $movement->note,
                'occurred_at' => $movement->occurredAt->toIso8601String(),
            ], $movements),
            'locations' => array_map(static fn (LocationData $location): array => [
                'id' => $location->id,
                'name' => $location->name,
                'code' => $location->code,
            ], array_values(array_filter($this->locations->all(), static fn (LocationData $location): bool => $location->active))),
            'open_sessions' => array_values(array_map(static fn (CashSessionData $session): array => [
                'id' => $session->id,
                'register_name' => $registerNames[$session->registerId] ?? '#'.$session->registerId,
            ], array_filter($currents))),
            'movement_types' => array_map(static fn (CashMovementType $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
            ], [CashMovementType::In, CashMovementType::Out, CashMovementType::Sale]),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('cash/Index', [
            ...$payload,
            'canManage' => Gate::allows('cash-management.manage'),
            'canManageRegisters' => Gate::allows('cash-management.registers.manage'),
        ]);
    }

    public function storeRegister(StoreRegisterRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('cash-management.registers.manage');

        /** @var array{location_id: int, name: string} $validated */
        $validated = $request->validated();

        try {
            $register = $this->cash->createRegister(
                locationId: (int) $validated['location_id'],
                name: $validated['name'],
                currencyCode: $this->currencyCode(),
                actorId: $this->actorId($request),
            );
        } catch (CashOperationRejected $exception) {
            throw ValidationException::withMessages([
                'location_id' => $this->cashErrorMessage($exception->reason),
            ]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['register' => [
                'id' => $register->id,
                'name' => $register->name,
                'location_id' => $register->locationId,
                'currency' => $register->currencyCode,
                'active' => $register->active,
            ]], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('cash-management::cash.register_created', ['name' => $register->name])]);

        return redirect()->route('cash.index');
    }

    public function open(OpenSessionRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('cash-management.manage');

        /** @var array{register_id: int, opening_float: string} $validated */
        $validated = $request->validated();

        try {
            $session = $this->cash->open(
                registerId: (int) $validated['register_id'],
                openingFloat: $validated['opening_float'],
                actorId: $this->actorId($request),
            );
        } catch (CashOperationRejected $exception) {
            throw ValidationException::withMessages([
                'opening_float' => $this->cashErrorMessage($exception->reason),
            ]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['session' => ['id' => $session->id, 'status' => $session->status->value]], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('cash-management::cash.session_opened')]);

        return redirect()->route('cash.index');
    }

    public function close(CloseSessionRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('cash-management.manage');

        /** @var array{session_id: int, counted_cash: string, note?: string|null} $validated */
        $validated = $request->validated();

        try {
            $session = $this->cash->close(
                sessionId: (int) $validated['session_id'],
                countedCash: $validated['counted_cash'],
                actorId: $this->actorId($request),
                note: $validated['note'] ?? null,
            );
        } catch (CashOperationRejected $exception) {
            throw ValidationException::withMessages([
                $exception->reason === 'justification_required' ? 'note' : 'counted_cash' => $this->cashErrorMessage($exception->reason),
            ]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json([
                'session' => [
                    'id' => $session->id,
                    'status' => $session->status->value,
                    'expected_cash' => $session->expectedCash,
                    'counted_cash' => $session->countedCash,
                    'difference' => $session->difference,
                ],
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('cash-management::cash.session_closed')]);

        return redirect()->route('cash.index');
    }

    public function storeMovement(StoreCashMovementRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('cash-management.manage');

        /** @var array{session_id: int, type: string, amount: string, reference?: string|null, operation_key?: string|null, note?: string|null} $validated */
        $validated = $request->validated();

        try {
            $movement = $this->cash->recordMovement(
                sessionId: (int) $validated['session_id'],
                type: CashMovementType::from($validated['type']),
                amount: $validated['amount'],
                note: $validated['note'] ?? null,
                actorId: $this->actorId($request),
                reference: $validated['reference'] ?? null,
                operationKey: $validated['operation_key'] ?? null,
            );
        } catch (CashOperationRejected $exception) {
            $field = match ($exception->reason) {
                'duplicate_reference', 'reference_required' => 'reference',
                'duplicate_operation' => 'operation_key',
                default => 'amount',
            };

            throw ValidationException::withMessages([
                $field => $this->cashErrorMessage($exception->reason),
            ]);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['movement' => [
                'id' => $movement->id,
                'session_id' => $movement->sessionId,
                'type' => $movement->type->value,
                'amount' => $movement->amount,
                'occurred_at' => $movement->occurredAt->toIso8601String(),
            ]], 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('cash-management::cash.movement_recorded')]);

        return redirect()->route('cash.index');
    }

    private function format(int $amount, string $currency, string $locale): string
    {
        return Money::ofMinor($amount, $currency)->format($locale);
    }

    private function cashErrorMessage(string $reason): string
    {
        return match ($reason) {
            'unknown_register' => __('cash-management::cash.errors.unknown_register'),
            'unknown_location' => __('cash-management::cash.errors.unknown_location'),
            'register_exists' => __('cash-management::cash.errors.register_exists'),
            'invalid_currency' => __('cash-management::cash.errors.invalid_currency'),
            'session_already_open' => __('cash-management::cash.errors.session_already_open'),
            'no_open_session' => __('cash-management::cash.errors.no_open_session'),
            'session_closed' => __('cash-management::cash.errors.session_closed'),
            'unknown_session' => __('cash-management::cash.errors.unknown_session'),
            'negative_cash' => __('cash-management::cash.errors.negative_cash'),
            'insufficient_cash' => __('cash-management::cash.errors.insufficient_cash'),
            'module_unavailable' => __('cash-management::cash.errors.module_unavailable'),
            'duplicate_reference' => __('cash-management::cash.errors.duplicate_reference'),
            'reference_required' => __('cash-management::cash.errors.reference_required'),
            'justification_required' => __('cash-management::cash.errors.justification_required'),
            'amount_too_large' => __('cash-management::cash.errors.amount_too_large'),
            'duplicate_operation' => __('cash-management::cash.errors.duplicate_operation'),
            default => __('cash-management::cash.errors.invalid_amount'),
        };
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
