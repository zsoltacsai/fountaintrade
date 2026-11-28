<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * @implements Scope<Model>
 */
final class TenantScope implements Scope
{
    public const string DEFAULT_COLUMN = 'tenant_id';

    /**
     * @param  Builder<covariant Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $tenantId = app(TenantContext::class)->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw MissingTenantContext::forModel($model::class);
        }

        $column = method_exists($model, 'getTenantIdColumn')
            ? $model->getTenantIdColumn()
            : self::DEFAULT_COLUMN;

        $builder->where(
            $model->qualifyColumn($column),
            ctype_digit($tenantId) ? (int) $tenantId : $tenantId,
        );
    }
}
