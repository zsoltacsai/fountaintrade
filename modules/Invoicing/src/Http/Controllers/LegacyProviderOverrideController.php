<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Http\Controllers;

use FountainTrade\Invoicing\Invoices\LegacyProviderOverrides;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class LegacyProviderOverrideController
{
    public function __construct(private readonly LegacyProviderOverrides $overrides) {}

    public function grant(Request $request): JsonResponse
    {
        [$administrator, $tenantId, $reason] = $this->input($request);

        return $this->apply(fn () => $this->overrides->grant($administrator, $tenantId, $reason), 'granted', $tenantId);
    }

    public function revoke(Request $request): JsonResponse
    {
        [$administrator, $tenantId, $reason] = $this->input($request);

        return $this->apply(fn () => $this->overrides->revoke($administrator, $tenantId, $reason), 'revoked', $tenantId);
    }

    /**
     * @return array{0: Authenticatable, 1: int|null, 2: string}
     */
    private function input(Request $request): array
    {
        $administrator = $request->user();
        abort_unless($administrator instanceof Authenticatable, 403);

        $validated = $request->validate([
            'tenant_id' => ['nullable', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);
        $tenantId = $validated['tenant_id'] ?? null;

        return [$administrator, is_int($tenantId) ? $tenantId : null, (string) $validated['reason']];
    }

    private function apply(callable $change, string $state, ?int $tenantId): JsonResponse
    {
        try {
            $change();
        } catch (AuthorizationException) {
            abort(403);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['tenant_id' => __('invoicing::invoicing.errors.unknown_tenant')]);
        }

        return response()->json(['state' => $state, 'scope' => $tenantId === null ? 'platform' : 'tenant', 'tenant_id' => $tenantId]);
    }
}
