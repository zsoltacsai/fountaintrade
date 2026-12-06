<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Import;

use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Catalog\Services\ProductInputNormalizer;
use FountainTrade\Catalog\Services\ProductRules;
use FountainTrade\Catalog\Services\ProductWriter;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportContext;
use FountainTrade\Core\Contracts\Import\ImportField;
use FountainTrade\Core\Contracts\Import\ImportFieldType;
use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Core\Contracts\Import\ImportMode;
use FountainTrade\Core\Contracts\Import\ImportOption;
use FountainTrade\Core\Contracts\Import\ImportOutcome;
use FountainTrade\Core\Contracts\Import\ImportPlan;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use FountainTrade\Core\Contracts\Import\ImportResult;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class ProductImportTarget implements ImportTarget
{
    private const array COLUMNS = ['sku', 'name', 'type', 'description', 'active', 'category'];

    public const array MESSAGE_KEYS = [
        'target' => 'catalog::import.target',
        'unknown_category' => 'catalog::import.issues.unknown_category',
        'limit_exceeded' => 'catalog::import.issues.limit_exceeded',
    ];

    /** @var array<string, int|null> */
    private array $categoryIds = [];

    /** @var array<int, int> */
    private array $appliedCounts = [];

    /** @var array<string, int> */
    private array $previewCounts = [];

    public function __construct(
        private readonly ProductInputNormalizer $normalizer,
        private readonly ProductRules $rules,
        private readonly ProductWriter $writer,
        private readonly Entitlements $entitlements,
        private readonly TenantContext $tenants,
    ) {}

    public function key(): string
    {
        return 'products';
    }

    public function module(): string
    {
        return 'catalog';
    }

    public function requiredPermission(): string
    {
        return 'catalog.products.manage';
    }

    public function featureFlag(): string
    {
        return 'import.products';
    }

    public function fields(): array
    {
        return [
            new ImportField('sku', 'catalog::import.fields.sku', required: true, maxLength: 64, aliases: ['sku', 'item code', 'product code', 'article number', 'item number', 'cikkszam', 'termekkod', 'cikkkod', 'azonosito'], isKey: true),
            new ImportField('name', 'catalog::import.fields.name', required: true, maxLength: 255, aliases: ['name', 'product name', 'item name', 'nev', 'termek neve', 'termeknev', 'megnevezes', 'elnevezes']),
            new ImportField('type', 'catalog::import.fields.type', ImportFieldType::Enum, enumValues: array_map(static fn (ProductType $type): string => $type->value, ProductType::cases()), enumAliases: $this->typeAliases(), aliases: ['type', 'product type', 'tipus', 'termektipus']),
            new ImportField('category', 'catalog::import.fields.category', maxLength: 120, aliases: ['category', 'product category', 'kategoria', 'termekkategoria', 'csoport', 'termekcsoport']),
            new ImportField('description', 'catalog::import.fields.description', maxLength: 5000, aliases: ['description', 'product description', 'leiras', 'termekleiras']),
            new ImportField('active', 'catalog::import.fields.active', ImportFieldType::Boolean, aliases: ['active', 'aktiv', 'allapot', 'status']),
        ];
    }

    public function options(): array
    {
        $typeLabels = [];

        foreach (ProductType::cases() as $type) {
            $typeLabels[$type->value] = 'catalog::products.types.'.$type->value;
        }

        return [
            new ImportOption('default_type', 'catalog::import.options.default_type', array_keys($typeLabels), ProductType::FinishedGood->value, 'catalog::import.options.default_type_help', $typeLabels),
        ];
    }

    public function naturalKeys(): array
    {
        return [['sku']];
    }

    public function plan(ImportRecord $record, ImportContext $context): ImportPlan
    {
        $resolution = $this->resolve($record, $context, false);

        return new ImportPlan(
            action: $resolution->action,
            entityId: $resolution->existing?->id,
            changedFields: $resolution->changed,
            issues: $resolution->issues,
            key: $resolution->key,
        );
    }

    public function apply(ImportRecord $record, ImportContext $context): ImportResult
    {
        return DB::transaction(function () use ($record, $context): ImportResult {
            $resolution = $this->resolve($record, $context, true);

            if ($resolution->action === ImportAction::Invalid) {
                return new ImportResult(ImportOutcome::Failed, $resolution->existing?->id, $resolution->issues, $resolution->key);
            }

            if ($resolution->action === ImportAction::Skip) {
                return new ImportResult(ImportOutcome::Skipped, $resolution->existing?->id, $resolution->issues, $resolution->key);
            }

            if ($resolution->action === ImportAction::Unchanged) {
                return new ImportResult(ImportOutcome::Unchanged, $resolution->existing?->id, $resolution->issues, $resolution->key);
            }

            $attributes = $this->attributesForWriter($resolution->merged);

            if ($resolution->existing === null) {
                $product = $this->writer->create($attributes, $context->actorId, $context->runId);

                return new ImportResult(ImportOutcome::Created, $product->id, $resolution->issues, $resolution->key);
            }

            $product = $this->writer->update($resolution->existing, $attributes, $context->actorId, $context->runId);

            return new ImportResult(ImportOutcome::Updated, $product->id, $resolution->issues, $resolution->key);
        });
    }

    private function resolve(ImportRecord $record, ImportContext $context, bool $lock): ProductResolution
    {
        $provided = $this->provided($record);
        $sku = $provided['sku'] ?? null;

        if (! is_string($sku) || $sku === '') {
            return ProductResolution::invalid([new ImportIssue('required_missing', 'sku')]);
        }

        $key = 'sku:'.ProductInputNormalizer::skuKey($sku);
        $existing = $this->lookup($sku, $lock);
        $issues = [];

        if (array_key_exists('category', $provided)) {
            $categoryName = $provided['category'];

            if (is_string($categoryName)) {
                $categoryId = $this->categoryId($categoryName);

                if ($categoryId === null) {
                    $issues[] = new ImportIssue('unknown_category', 'category');
                }

                $provided['category_id'] = $categoryId;
            } else {
                $provided['category_id'] = null;
            }
        }

        unset($provided['category']);

        if ($existing !== null && $context->option('on_existing', 'update') === 'skip') {
            return new ProductResolution(ImportAction::Skip, $existing, $key, [], $issues, []);
        }

        $merged = $existing === null
            ? $this->forCreate($provided, $context)
            : $this->forUpdate($existing, $provided);

        $issues = [...$issues, ...$this->validate($merged, $existing)];

        if ($this->hasErrors($issues)) {
            return ProductResolution::invalid($issues, $existing, $key);
        }

        if ($existing === null) {
            if (! $this->claimSlot($context)) {
                return ProductResolution::invalid([...$issues, new ImportIssue('limit_exceeded')], null, $key);
            }

            return new ProductResolution(ImportAction::Create, null, $key, $this->reported(array_keys($provided)), $issues, $merged);
        }

        $changed = $this->changedFields($existing, $merged, array_keys($provided));

        return new ProductResolution($changed === [] ? ImportAction::Unchanged : ImportAction::Update, $existing, $key, $this->reported($changed), $issues, $merged);
    }

    /**
     * @return array<string, mixed>
     */
    private function provided(ImportRecord $record): array
    {
        $normalized = $this->normalizer->normalize($record->values);
        $provided = [];

        foreach (self::COLUMNS as $column) {
            if (! $record->has($column)) {
                continue;
            }

            if (in_array($column, ['type', 'active'], true) && $record->get($column) === null) {
                continue;
            }

            $provided[$column] = match ($column) {
                'sku', 'name' => $normalized[$column],
                'description' => $normalized['description'],
                'type' => is_string($record->get('type')) ? mb_strtolower(trim((string) $record->get('type'))) : null,
                'active' => is_bool($record->get('active')) ? $record->get('active') : null,
                'category' => $this->categoryName($record->get('category')),
            };
        }

        return $provided;
    }

    private function categoryName(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $name = trim($value);

        return $name === '' ? null : $name;
    }

    /**
     * @param  array<string, mixed>  $provided
     * @return array<string, mixed>
     */
    private function forCreate(array $provided, ImportContext $context): array
    {
        $merged = array_replace(['sku' => null, 'name' => null, 'type' => null, 'description' => null, 'active' => null, 'category_id' => null], $provided);
        $merged['active'] ??= true;
        $merged['type'] ??= $context->option('default_type', ProductType::FinishedGood->value);

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $provided
     * @return array<string, mixed>
     */
    private function forUpdate(Product $existing, array $provided): array
    {
        unset($provided['sku']);

        return array_replace($this->current($existing), $provided);
    }

    /**
     * @return array<string, mixed>
     */
    private function current(Product $product): array
    {
        return [
            'sku' => $product->sku,
            'name' => $product->name,
            'type' => $product->type->value,
            'description' => $product->description,
            'active' => $product->active,
            'category_id' => $product->category_id,
        ];
    }

    /**
     * @param  array<string, mixed>  $merged
     * @return list<ImportIssue>
     */
    private function validate(array $merged, ?Product $existing): array
    {
        $validator = Validator::make($merged, $this->rules->rules($existing?->id));

        if (! $validator->fails()) {
            return [];
        }

        $issues = [];

        foreach ($validator->failed() as $field => $rules) {
            $rule = strtolower((string) array_key_first($rules));

            $issues[] = new ImportIssue(match ($rule) {
                'required' => 'required_missing',
                'max', 'size' => 'value_too_long',
                default => 'invalid_value',
            }, $field === 'category_id' ? 'category' : (string) $field);
        }

        return $issues;
    }

    /**
     * @param  list<ImportIssue>  $issues
     */
    private function hasErrors(array $issues): bool
    {
        foreach ($issues as $issue) {
            if ($issue->isError()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $merged
     * @param  list<string>  $providedFields
     * @return list<string>
     */
    private function changedFields(Product $existing, array $merged, array $providedFields): array
    {
        $current = $this->current($existing);
        $changed = [];

        foreach ($providedFields as $field) {
            if (array_key_exists($field, $merged) && array_key_exists($field, $current) && $merged[$field] !== $current[$field]) {
                $changed[] = $field;
            }
        }

        return $changed;
    }

    /**
     * @param  list<string>  $fields
     * @return list<string>
     */
    private function reported(array $fields): array
    {
        return array_map(static fn (string $field): string => $field === 'category_id' ? 'category' : $field, $fields);
    }

    /**
     * @param  array<string, mixed>  $merged
     * @return array{sku: string, name: string, type: ProductType, category_id?: int|null, description?: string|null, active?: bool}
     */
    private function attributesForWriter(array $merged): array
    {
        /** @var array{sku: string, name: string, type: string, category_id?: int|null, description?: string|null, active?: bool} $merged */
        return [...$merged, 'type' => ProductType::from($merged['type'])];
    }

    private function lookup(string $sku, bool $lock): ?Product
    {
        $query = Product::query()->where('sku', $sku)->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function categoryId(string $name): ?int
    {
        $cacheKey = (int) ($this->tenants->currentTenantId() ?? 0).'|'.mb_strtolower($name);

        if (! array_key_exists($cacheKey, $this->categoryIds)) {
            $this->categoryIds[$cacheKey] = ProductCategory::query()->where('name', $name)->value('id');
        }

        return $this->categoryIds[$cacheKey];
    }

    private function claimSlot(ImportContext $context): bool
    {
        $limit = $this->entitlements->limit('products');

        if ($limit === null) {
            return true;
        }

        $tenantId = (int) ($this->tenants->currentTenantId() ?? 0);

        if ($context->mode === ImportMode::Apply) {
            $count = $this->appliedCounts[$tenantId] ??= Product::query()->count();

            if ($count + 1 > $limit) {
                $count = Product::query()->count();
            }

            $this->appliedCounts[$tenantId] = $count;

            if ($count + 1 > $limit) {
                return false;
            }

            $this->appliedCounts[$tenantId] = $count + 1;

            return true;
        }

        $bucket = $tenantId.':'.$context->runId.':'.$context->mode->value;
        $this->previewCounts[$bucket] ??= Product::query()->count();

        if ($limit < $this->previewCounts[$bucket] + 1) {
            return false;
        }

        $this->previewCounts[$bucket]++;

        return true;
    }

    /**
     * @return array<string, string>
     */
    private function typeAliases(): array
    {
        $aliases = [];

        foreach (ProductType::cases() as $type) {
            foreach (['hu', 'en'] as $locale) {
                $aliases[mb_strtolower(trim(__('catalog::products.types.'.$type->value, [], $locale)))] = $type->value;
            }
        }

        return $aliases;
    }
}
