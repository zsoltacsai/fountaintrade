<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use FountainTrade\Catalog\Models\ProductBrand;
use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;

final class ProductLookups
{
    /** @var array<string, int> */
    private array $found = [];

    public function __construct(private readonly TenantContext $tenants, private readonly AuditLog $audit) {}

    public function categoryId(string $name, bool $create, ?int $actorId, ?int $importRunId): ?int
    {
        return $this->resolve(ProductCategory::class, 'category', 'catalog.category.created', 'catalog_category', $name, $create, $actorId, $importRunId);
    }

    public function brandId(string $name, bool $create, ?int $actorId, ?int $importRunId): ?int
    {
        return $this->resolve(ProductBrand::class, 'brand', 'catalog.brand.created', 'catalog_brand', $name, $create, $actorId, $importRunId);
    }

    public function categoryArchived(string $name): bool
    {
        return $this->archived(ProductCategory::class, $name);
    }

    public function brandArchived(string $name): bool
    {
        return $this->archived(ProductBrand::class, $name);
    }

    /**
     * @param  class-string<ProductCategory|ProductBrand>  $model
     */
    private function archived(string $model, string $name): bool
    {
        return $model::query()->onlyTrashed()->where('name', $name)->exists()
            && ! $model::query()->where('name', $name)->exists();
    }

    /**
     * @param  class-string<ProductCategory|ProductBrand>  $model
     */
    private function resolve(string $model, string $kind, string $action, string $subject, string $name, bool $create, ?int $actorId, ?int $importRunId): ?int
    {
        $tenantId = (int) ($this->tenants->currentTenantId() ?? 0);
        $cacheKey = $kind.'|'.$tenantId.'|'.mb_strtolower($name);

        if (! $create) {
            if (! array_key_exists($cacheKey, $this->found)) {
                $id = $this->existingId($model, $name);

                if ($id === null) {
                    return null;
                }

                $this->found[$cacheKey] = $id;
            }

            return $this->found[$cacheKey];
        }

        $existing = $this->existingId($model, $name, false, true);

        if ($existing !== null) {
            return $existing;
        }

        try {
            $created = $model::query()->create(['name' => $name]);
        } catch (UniqueConstraintViolationException $exception) {
            $concurrent = $this->existingId($model, $name, true, true);

            if ($concurrent === null) {
                throw $exception;
            }

            return $concurrent;
        }

        $this->audit->record(new AuditEntry(
            action: $action,
            tenantId: $tenantId,
            actorId: $actorId,
            subjectType: $subject,
            subjectId: $created->getKey(),
            context: array_filter([$kind.'_id' => $created->getKey(), 'name' => $name, 'import_run_id' => $importRunId], static fn (mixed $value): bool => $value !== null),
            occurredAt: now()->toImmutable(),
        ));

        return (int) $created->getKey();
    }

    /**
     * @param  class-string<ProductCategory|ProductBrand>  $model
     */
    private function existingId(string $model, string $name, bool $latest = false, bool $withArchived = false): ?int
    {
        $query = $model::query()->where('name', $name);

        if ($withArchived) {
            $query->withTrashed();
        }

        $id = ($latest ? $query->lockForUpdate() : $query)->value('id');

        if ($id !== null && $withArchived) {
            $model::query()->withTrashed()->whereKey($id)->restore();
        }

        return $id === null ? null : (int) $id;
    }
}
