<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Services;

use Closure;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Entitlements\LimitExceeded;
use FountainTrade\Core\Contracts\Entitlements\QuotaGate;
use FountainTrade\Inventory\Models\Location;
use Illuminate\Validation\ValidationException;

final readonly class LocationQuota
{
    public function __construct(private QuotaGate $gate, private Entitlements $entitlements) {}

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $write
     * @return TResult
     */
    public function guard(Closure $write, string $field = 'code'): mixed
    {
        try {
            return $this->gate->within('locations', static fn (): int => Location::query()->where('active', true)->count(), $write);
        } catch (LimitExceeded) {
            throw ValidationException::withMessages([$field => __('inventory::inventory.locations.errors.limit_exceeded')]);
        }
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $write
     * @return TResult
     */
    public function guardInactive(Closure $write, string $field = 'code'): mixed
    {
        try {
            return $this->gate->within(
                'locations',
                static fn (): int => 0,
                fn (): mixed => $this->entitlements->hasPlan() ? $write() : throw LimitExceeded::forLimit('locations', 0, 0),
                0,
            );
        } catch (LimitExceeded) {
            throw ValidationException::withMessages([$field => __('inventory::inventory.locations.errors.limit_exceeded')]);
        }
    }
}
