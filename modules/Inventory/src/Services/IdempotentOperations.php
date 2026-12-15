<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Services;

use Closure;
use FountainTrade\Inventory\Contracts\OperationKeyReused;
use FountainTrade\Inventory\Models\Operation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

final readonly class IdempotentOperations
{
    /**
     * @template TResult of object
     *
     * @param  array<string, mixed>  $payload
     * @param  Closure(): array{0: int, 1: TResult}  $perform
     * @param  Closure(int): TResult  $replay
     * @return array{0: TResult, 1: bool}
     *
     * @throws OperationKeyReused
     * @throws Throwable
     */
    public function run(string $kind, ?string $key, array $payload, Closure $perform, Closure $replay): array
    {
        if ($key === null || $key === '') {
            return [$perform()[1], false];
        }

        $fingerprint = hash('sha256', (string) json_encode([$kind, $payload], JSON_THROW_ON_ERROR));
        $existing = $this->existing($key);

        if ($existing !== null) {
            return [$this->replayed($existing, $kind, $fingerprint, $replay, $key), true];
        }

        try {
            return [$this->book($kind, $key, $fingerprint, $perform), false];
        } catch (UniqueConstraintViolationException) {
            $existing = $this->existing($key) ?? throw OperationKeyReused::forKey($key);

            return [$this->replayed($existing, $kind, $fingerprint, $replay, $key), true];
        }
    }

    private function existing(string $key): ?Operation
    {
        return Operation::query()->where('operation_key', $key)->first();
    }

    /**
     * @template TResult of object
     *
     * @param  Closure(int): TResult  $replay
     * @return TResult
     */
    private function replayed(Operation $operation, string $kind, string $fingerprint, Closure $replay, string $key): object
    {
        if ($operation->kind !== $kind || $operation->fingerprint !== $fingerprint || $operation->result_id === null) {
            throw OperationKeyReused::forKey($key);
        }

        return $replay($operation->result_id);
    }

    /**
     * @template TResult of object
     *
     * @param  Closure(): array{0: int, 1: TResult}  $perform
     * @return TResult
     */
    private function book(string $kind, string $key, string $fingerprint, Closure $perform): object
    {
        return DB::connection()->transaction(function () use ($kind, $key, $fingerprint, $perform): object {
            $operation = Operation::query()->create(['kind' => $kind, 'operation_key' => $key, 'fingerprint' => $fingerprint]);
            [$resultId, $result] = $perform();
            $operation->result_id = $resultId;
            $operation->save();

            return $result;
        });
    }
}
