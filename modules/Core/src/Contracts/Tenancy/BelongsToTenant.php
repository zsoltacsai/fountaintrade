<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(static function (Model $model): void {
            $column = self::tenantColumnFor($model);
            $currentTenantId = app(TenantContext::class)->currentTenantId();
            $existing = $model->getAttribute($column);

            if ($currentTenantId === null || $currentTenantId === '') {
                if ($existing === null || $existing === '') {
                    throw MissingTenantContext::forModel($model::class);
                }

                return;
            }

            if ($existing !== null && $existing !== '' && (is_int($existing) || is_string($existing)) && (string) $existing !== $currentTenantId) {
                throw MissingTenantContext::mismatchedTenant($model::class, $currentTenantId, (string) $existing);
            }

            $model->setAttribute($column, ctype_digit($currentTenantId) ? (int) $currentTenantId : $currentTenantId);
        });

        static::updating(static function (Model $model): void {
            self::assertModelBelongsToCurrentTenant($model, allowDirtyTenantColumn: false);
        });

        static::deleting(static function (Model $model): void {
            self::assertModelBelongsToCurrentTenant($model, allowDirtyTenantColumn: true);
        });
    }

    private static function assertModelBelongsToCurrentTenant(Model $model, bool $allowDirtyTenantColumn): void
    {
        $currentTenantId = app(TenantContext::class)->currentTenantId();

        if ($currentTenantId === null || $currentTenantId === '') {
            return;
        }

        $column = self::tenantColumnFor($model);
        $original = $model->getOriginal($column);

        if ($original !== null && $original !== '' && (is_int($original) || is_string($original)) && (string) $original !== $currentTenantId) {
            throw MissingTenantContext::mismatchedTenant($model::class, $currentTenantId, (string) $original);
        }

        if (! $allowDirtyTenantColumn && $model->isDirty($column)) {
            $given = $model->getAttribute($column);
            $givenString = is_int($given) || is_string($given) ? (string) $given : '';

            throw MissingTenantContext::mismatchedTenant($model::class, $currentTenantId, $givenString);
        }
    }

    /**
     * @return Builder<static>
     */
    public static function withoutTenantScope(): Builder
    {
        return static::withoutGlobalScope(TenantScope::class);
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function forTenant(int|string|Model $tenant, Closure $callback): mixed
    {
        $tenantId = $tenant instanceof Model ? $tenant->getKey() : $tenant;

        if (! is_int($tenantId) && ! is_string($tenantId)) {
            throw MissingTenantContext::forModel(static::class);
        }

        return app(ManagesTenantContext::class)->runAs($tenantId, $callback);
    }

    public function getTenantIdColumn(): string
    {
        return TenantScope::DEFAULT_COLUMN;
    }

    private static function tenantColumnFor(Model $model): string
    {
        return method_exists($model, 'getTenantIdColumn')
            ? $model->getTenantIdColumn()
            : TenantScope::DEFAULT_COLUMN;
    }
}
