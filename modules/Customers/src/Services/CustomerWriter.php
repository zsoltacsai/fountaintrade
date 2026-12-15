<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Services;

use Carbon\CarbonInterface;
use Closure;
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Events\CustomerCreated;
use FountainTrade\Customers\Events\CustomerUpdated;
use FountainTrade\Customers\Exceptions\CustomerAnonymized;
use FountainTrade\Customers\Exceptions\CustomerChangedMeanwhile;
use FountainTrade\Customers\Exceptions\TaxNumberAlreadyUsed;
use FountainTrade\Customers\Models\Customer;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class CustomerWriter
{
    private const int SNAPSHOT_CONFLICT = 1020;

    public function __construct(private CustomerTaxNumberValidator $taxNumbers) {}

    /**
     * @param  array{name: string, type: CustomerType, email?: string|null, phone?: string|null, tax_number?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool}  $attributes
     *
     * @throws TaxNumberAlreadyUsed
     * @throws ValidationException
     */
    public function create(array $attributes, ?int $actorId, ?int $importRunId = null): Customer
    {
        $key = CustomerInputNormalizer::taxNumberKey($attributes['tax_number'] ?? null);
        $this->assertValidTaxNumber($attributes);

        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $attributes, $key, $actorId, $importRunId): Customer {
            $claim = $this->claimOf($key);
            $this->assertTaxNumberFree($claim, null);

            $customer = $this->claiming($claim, null, static fn (): Customer => Customer::query()->create([
                'name' => $attributes['name'],
                'type' => $attributes['type'],
                'email' => $attributes['email'] ?? null,
                'phone' => $attributes['phone'] ?? null,
                'tax_number' => $attributes['tax_number'] ?? null,
                'tax_number_key' => $key,
                'tax_number_claim' => $claim,
                'country_code' => $attributes['country_code'] ?? null,
                'postal_code' => $attributes['postal_code'] ?? null,
                'city' => $attributes['city'] ?? null,
                'address_line' => $attributes['address_line'] ?? null,
                'notes' => $attributes['notes'] ?? null,
                'active' => $attributes['active'] ?? true,
            ]));

            $event = new CustomerCreated(
                tenantId: $customer->tenant_id,
                customerId: $customer->id,
                name: $customer->name,
                type: $customer->type,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
                importRunId: $importRunId,
            );

            $connection->afterCommit(static fn () => event($event));

            return $customer;
        });
    }

    /**
     * @param  array{name: string, type: CustomerType, email?: string|null, phone?: string|null, tax_number?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool}  $attributes
     *
     * @throws CustomerAnonymized
     * @throws CustomerChangedMeanwhile
     * @throws TaxNumberAlreadyUsed
     * @throws ValidationException
     */
    public function update(Customer $customer, array $attributes, ?int $actorId, ?int $importRunId = null, ?CarbonInterface $expectedUpdatedAt = null): Customer
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $customer, $attributes, $actorId, $importRunId, $expectedUpdatedAt): Customer {
            $customer = Customer::query()->whereKey($customer->getKey())->lockForUpdate()->firstOrFail();

            if ($customer->isAnonymized()) {
                throw new CustomerAnonymized($customer->id);
            }

            if ($expectedUpdatedAt !== null && $customer->updated_at?->getTimestamp() !== $expectedUpdatedAt->getTimestamp()) {
                throw new CustomerChangedMeanwhile($customer->id);
            }

            $key = CustomerInputNormalizer::taxNumberKey($attributes['tax_number'] ?? null);
            $keyChanged = ($key ?? '') !== ($customer->tax_number_key ?? '');
            $claim = $this->claimOf($key);

            if ($keyChanged) {
                $this->assertValidTaxNumber($attributes);
                $this->assertTaxNumberFree($claim, $customer->id);
            }

            $customer->fill([
                'name' => $attributes['name'],
                'type' => $attributes['type'],
                'email' => $attributes['email'] ?? null,
                'phone' => $attributes['phone'] ?? null,
                'tax_number' => $attributes['tax_number'] ?? null,
                'tax_number_key' => $key,
                'country_code' => $attributes['country_code'] ?? null,
                'postal_code' => $attributes['postal_code'] ?? null,
                'city' => $attributes['city'] ?? null,
                'address_line' => $attributes['address_line'] ?? null,
                'notes' => $attributes['notes'] ?? null,
            ]);

            if ($keyChanged) {
                $customer->tax_number_claim = $claim;
            }

            if (array_key_exists('active', $attributes)) {
                $customer->active = $attributes['active'];
            }

            $this->claiming($keyChanged ? $claim : null, $customer->id, static fn (): bool => $customer->save());

            $event = new CustomerUpdated(
                tenantId: $customer->tenant_id,
                customerId: $customer->id,
                name: $customer->name,
                type: $customer->type,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
                importRunId: $importRunId,
            );

            $connection->afterCommit(static fn () => event($event));

            return $customer;
        });
    }

    /**
     * @param  array{name: string, type: CustomerType, tax_number?: string|null, country_code?: string|null}  $attributes
     *
     * @throws ValidationException
     */
    private function assertValidTaxNumber(array $attributes): void
    {
        $taxNumber = $attributes['tax_number'] ?? null;

        if ($taxNumber === null || $taxNumber === '') {
            return;
        }

        $failure = $this->taxNumbers->failure($taxNumber, $attributes['type'], $attributes['country_code'] ?? null);

        if ($failure !== null) {
            throw ValidationException::withMessages(['tax_number' => [__('customers::customers.validation.'.$failure)]]);
        }
    }

    private function claimOf(?string $key): ?string
    {
        return $key === null || $key === '' ? null : $key;
    }

    /**
     * @throws TaxNumberAlreadyUsed
     */
    private function assertTaxNumberFree(?string $claim, ?int $exceptId): void
    {
        if ($claim === null) {
            return;
        }

        $query = Customer::query()->where('tax_number_key', $claim);

        if ($exceptId !== null) {
            $query->whereKeyNot($exceptId);
        }

        if ($query->exists()) {
            throw new TaxNumberAlreadyUsed;
        }
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $write
     * @return TResult
     *
     * @throws TaxNumberAlreadyUsed
     */
    private function claiming(?string $claim, ?int $exceptId, Closure $write): mixed
    {
        if ($claim === null) {
            return $write();
        }

        $connection = DB::connection();

        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                return $connection->transaction($write);
            } catch (UniqueConstraintViolationException) {
                if (! $this->releaseStaleClaim($claim, $exceptId)) {
                    throw new TaxNumberAlreadyUsed;
                }
            }
        }

        throw new TaxNumberAlreadyUsed;
    }

    private function releaseStaleClaim(string $claim, ?int $exceptId): bool
    {
        $query = Customer::query()->where('tax_number_claim', $claim);

        if ($exceptId !== null) {
            $query->whereKeyNot($exceptId);
        }

        $holder = $query->first();

        if ($holder === null) {
            return true;
        }

        if ($holder->tax_number_key === $claim && ! $holder->isAnonymized()) {
            return false;
        }

        try {
            DB::table('customers_customers')
                ->where('tenant_id', $holder->tenant_id)
                ->where('id', $holder->id)
                ->where('tax_number_claim', $claim)
                ->update(['tax_number_claim' => null]);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === self::SNAPSHOT_CONFLICT) {
                return false;
            }

            throw $exception;
        }

        return true;
    }
}
