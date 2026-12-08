<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Import;

use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductBarcode;
use FountainTrade\Catalog\Models\ProductBrand;
use FountainTrade\Catalog\Models\ProductCategory;
use FountainTrade\Catalog\Services\BarcodeNormalizer;
use FountainTrade\Catalog\Services\ProductAttributeChecks;
use FountainTrade\Catalog\Services\ProductBarcodeConflict;
use FountainTrade\Catalog\Services\ProductDeletion;
use FountainTrade\Catalog\Services\ProductInputNormalizer;
use FountainTrade\Catalog\Services\ProductLookups;
use FountainTrade\Catalog\Services\ProductPricing;
use FountainTrade\Catalog\Services\ProductRules;
use FountainTrade\Catalog\Services\ProductWriter;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportChange;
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
use FountainTrade\Core\Contracts\Import\ImportRevertGuards;
use FountainTrade\Core\Contracts\Import\ImportSeverity;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Core\Contracts\Import\RevertResult;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class ProductImportTarget implements ImportTarget
{
    private const array COLUMNS = ['sku', 'name', 'type', 'description', 'active', 'category', 'brand', 'unit', 'barcode', 'secondary_barcodes', 'sale_price_net', 'sale_price_gross', 'purchase_price_net', 'vat_rate'];

    private const array COMMERCIAL = ['unit', 'barcode', 'secondary_barcodes', 'sale_price_net', 'sale_price_gross', 'purchase_price_net', 'vat_rate_code'];

    private const array VAT_ALIASES = ['aam' => 'aam', 'alanyi' => 'aam', 'alanyiadomentes' => 'aam', 'tam' => 'tam', 'targyi' => 'tam', 'targyiadomentes' => 'tam'];

    public const array MESSAGE_KEYS = [
        'target' => 'catalog::import.target',
        'unknown_category' => 'catalog::import.issues.unknown_category',
        'unknown_brand' => 'catalog::import.issues.unknown_brand',
        'limit_exceeded' => 'catalog::import.issues.limit_exceeded',
        'product_archived' => 'catalog::import.issues.product_archived',
        'invalid_barcode' => 'catalog::import.issues.invalid_barcode',
        'duplicate_barcode' => 'catalog::import.issues.duplicate_barcode',
        'duplicate_barcode_in_file' => 'catalog::import.issues.duplicate_barcode_in_file',
        'barcode_checksum' => 'catalog::import.issues.barcode_checksum',
        'category_restored' => 'catalog::import.issues.category_restored',
        'brand_restored' => 'catalog::import.issues.brand_restored',
        'negative_price' => 'catalog::import.issues.negative_price',
        'invalid_price' => 'catalog::import.issues.invalid_price',
        'unknown_vat_rate' => 'catalog::import.issues.unknown_vat_rate',
        'price_vat_mismatch' => 'catalog::import.issues.price_vat_mismatch',
    ];

    /** @var array<int, int> */
    private array $appliedCounts = [];

    /** @var array<string, int> */
    private array $previewCounts = [];

    private string $fileBucket = '';

    /** @var array<string, string> */
    private array $fileBarcodes = [];

    public function __construct(
        private readonly ProductInputNormalizer $normalizer,
        private readonly ProductRules $rules,
        private readonly ProductWriter $writer,
        private readonly Entitlements $entitlements,
        private readonly TenantContext $tenants,
        private readonly ProductAttributeChecks $checks,
        private readonly ProductPricing $pricing,
        private readonly ProductDeletion $deletion,
        private readonly ImportRevertGuards $guards,
        private readonly ProductLookups $lookups,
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
            new ImportField('brand', 'catalog::import.fields.brand', maxLength: 120, aliases: ['brand', 'manufacturer', 'marka', 'gyarto', 'termekmarka']),
            new ImportField('description', 'catalog::import.fields.description', maxLength: 5000, aliases: ['description', 'product description', 'leiras', 'termekleiras']),
            new ImportField('active', 'catalog::import.fields.active', ImportFieldType::Boolean, aliases: ['active', 'aktiv', 'allapot', 'status']),
            new ImportField('barcode', 'catalog::import.fields.barcode', maxLength: 64, aliases: ['barcode', 'ean', 'ean13', 'ean 13', 'gtin', 'upc', 'vonalkod', 'vonalkod 1', 'elsodleges vonalkod']),
            new ImportField('secondary_barcodes', 'catalog::import.fields.secondary_barcodes', maxLength: 640, aliases: ['secondary barcodes', 'secondary barcode', 'other barcodes', 'masodlagos vonalkod', 'masodlagos vonalkodok', 'tovabbi vonalkodok']),
            new ImportField('unit', 'catalog::import.fields.unit', maxLength: 32, aliases: ['unit', 'unit of measure', 'uom', 'egyseg', 'mertekegyseg', 'mennyisegi egyseg', 'me']),
            new ImportField('sale_price_net', 'catalog::import.fields.sale_price_net', ImportFieldType::Decimal, aliases: ['sale price net', 'net sale price', 'net price', 'netto eladasi ar', 'netto ar', 'netto egysegar']),
            new ImportField('sale_price_gross', 'catalog::import.fields.sale_price_gross', ImportFieldType::Decimal, aliases: ['sale price gross', 'gross sale price', 'gross price', 'brutto eladasi ar', 'brutto ar', 'brutto egysegar']),
            new ImportField('purchase_price_net', 'catalog::import.fields.purchase_price_net', ImportFieldType::Decimal, aliases: ['purchase price net', 'net purchase price', 'cost price', 'netto beszerzesi ar', 'beszerzesi ar', 'netto beszerzesi egysegar']),
            new ImportField('vat_rate', 'catalog::import.fields.vat_rate', maxLength: 32, aliases: ['vat', 'vat rate', 'tax rate', 'afa', 'afa kulcs', 'afakulcs', 'afa %']),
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
            new ImportOption('create_missing', 'catalog::import.options.create_missing', ['off', 'on'], 'off', 'catalog::import.options.create_missing_help', ['off' => 'catalog::import.options.off', 'on' => 'catalog::import.options.on']),
            new ImportOption('sku_from_barcode', 'catalog::import.options.sku_from_barcode', ['off', 'on'], 'off', 'catalog::import.options.sku_from_barcode_help', ['off' => 'catalog::import.options.off', 'on' => 'catalog::import.options.on']),
        ];
    }

    public function naturalKeys(): array
    {
        return [['sku'], ['barcode']];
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

            $previous = $resolution->existing === null ? [] : $this->state($resolution->existing);

            try {
                if ($resolution->existing === null) {
                    $product = $this->writer->create($attributes, $context->actorId, $context->runId);

                    return new ImportResult(ImportOutcome::Created, $product->id, $resolution->issues, $resolution->key, $this->change(ImportOutcome::Created, $product, []));
                }

                $product = $this->writer->update($resolution->existing, $attributes, $context->actorId, $context->runId);
            } catch (ProductBarcodeConflict) {
                return new ImportResult(ImportOutcome::Failed, $resolution->existing?->id, [...$resolution->issues, new ImportIssue('duplicate_barcode', 'barcode')], $resolution->key);
            }

            return new ImportResult(ImportOutcome::Updated, $product->id, $resolution->issues, $resolution->key, $this->change(ImportOutcome::Updated, $product, $previous));
        });
    }

    public function revert(ImportChange $change, ImportContext $context): RevertResult
    {
        return DB::transaction(function () use ($change, $context): RevertResult {
            $product = Product::query()->with('barcodes')->whereKey((int) $change->entityId)->lockForUpdate()->first();

            if ($product === null) {
                return RevertResult::skipped('record_missing');
            }

            if (! $change->matches(ImportChange::fingerprint($this->state($product)))) {
                return RevertResult::skipped('modified_since_import');
            }

            if ($change->action === ImportOutcome::Created) {
                if ($product->variants()->exists() || $this->guards->isReferenced('products', $product->id)) {
                    return RevertResult::skipped('record_in_use');
                }

                $this->deletion->delete($product, $context->actorId);

                return RevertResult::reverted();
            }

            if (($change->before['category_id'] ?? null) !== null && ! ProductCategory::query()->whereKey($change->before['category_id'])->exists()) {
                return RevertResult::skipped('previous_value_invalid');
            }

            if (($change->before['brand_id'] ?? null) !== null && ! ProductBrand::query()->whereKey($change->before['brand_id'])->exists()) {
                return RevertResult::skipped('previous_value_invalid');
            }

            try {
                $this->writer->restore($product, $change->before, $context->actorId, $context->runId);
            } catch (ProductBarcodeConflict) {
                return RevertResult::skipped('key_conflict');
            }

            return RevertResult::reverted();
        });
    }

    /**
     * @param  array<string, scalar|null>  $before
     */
    private function change(ImportOutcome $action, Product $product, array $before): ImportChange
    {
        $fresh = Product::query()->with('barcodes')->whereKey($product->id)->firstOrFail();

        return new ImportChange($action, $product->id, $before, ImportChange::fingerprint($this->state($fresh)));
    }

    /**
     * @return array<string, scalar|null>
     */
    private function state(Product $product): array
    {
        $product->loadMissing('barcodes');
        $secondary = $product->secondaryBarcodes();
        sort($secondary);

        return [
            'sku' => $product->sku,
            'name' => $product->name,
            'type' => $product->type->value,
            'description' => $product->description,
            'active' => $product->active,
            'category_id' => $product->category_id,
            'brand_id' => $product->brand_id,
            'unit' => $product->unit,
            'price_currency' => $product->price_currency,
            'sale_price_net' => $product->sale_price_net,
            'sale_price_gross' => $product->sale_price_gross,
            'purchase_price_net' => $product->purchase_price_net,
            'vat_rate_code' => $product->vat_rate_code,
            'barcode' => $product->primaryBarcode(),
            'secondary_barcodes' => json_encode($secondary, JSON_THROW_ON_ERROR),
        ];
    }

    private function resolve(ImportRecord $record, ImportContext $context, bool $lock): ProductResolution
    {
        $provided = $this->provided($record);
        $sku = $provided['sku'] ?? null;

        if (! is_string($sku) || $sku === '') {
            $derived = $context->option('sku_from_barcode', 'off') === 'on' && is_string($provided['barcode'] ?? null)
                ? BarcodeNormalizer::canonical($provided['barcode'])
                : null;

            if ($derived === null) {
                return ProductResolution::invalid([new ImportIssue('required_missing', 'sku')]);
            }

            $key = 'barcode:'.BarcodeNormalizer::key($derived);
            $existing = $this->lookupByBarcode($derived, $lock);

            if ($existing === null) {
                $provided['sku'] = $derived;
            }
        } else {
            $key = 'sku:'.ProductInputNormalizer::skuKey($sku);
            $existing = $this->lookup($sku, $lock);
        }

        if ($existing !== null && $existing->trashed()) {
            return ProductResolution::invalid([new ImportIssue('product_archived', 'sku')], $existing, $key);
        }

        $issues = [];

        $creating = $context->option('create_missing', 'off') === 'on';
        $persist = $creating && $context->mode !== ImportMode::Plan;

        if (array_key_exists('category', $provided)) {
            $categoryName = $provided['category'];

            if (is_string($categoryName)) {
                if ($creating && $this->lookups->categoryArchived($categoryName)) {
                    $issues[] = new ImportIssue('category_restored', 'category', ImportSeverity::Warning);
                }

                $categoryId = $this->lookups->categoryId($categoryName, $persist, $context->actorId, $context->runId);

                if ($categoryId === null && ! $creating) {
                    $issues[] = new ImportIssue('unknown_category', 'category');
                }

                $provided['category_id'] = $categoryId;
            } else {
                $provided['category_id'] = null;
            }
        }

        if (array_key_exists('brand', $provided)) {
            $brandName = $provided['brand'];

            if (is_string($brandName)) {
                if ($creating && $this->lookups->brandArchived($brandName)) {
                    $issues[] = new ImportIssue('brand_restored', 'brand', ImportSeverity::Warning);
                }

                $brandId = $this->lookups->brandId($brandName, $persist, $context->actorId, $context->runId);

                if ($brandId === null && ! $creating) {
                    $issues[] = new ImportIssue('unknown_brand', 'brand');
                }

                $provided['brand_id'] = $brandId;
            } else {
                $provided['brand_id'] = null;
            }
        }

        unset($provided['category'], $provided['brand']);

        if ($existing !== null && $context->option('on_existing', 'update') === 'skip') {
            return new ProductResolution(ImportAction::Skip, $existing, $key, [], $issues, []);
        }

        $merged = $existing === null
            ? $this->forCreate($provided, $context)
            : $this->forUpdate($existing, $provided);

        $issues = [...$issues, ...$this->validate($merged, $existing), ...$this->commercialIssues($merged, $existing)];

        if (! $this->hasErrors($issues)) {
            $issues = [...$issues, ...$this->fileBarcodeIssues($merged, $context, $key)];
        }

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

            if ($column === 'vat_rate') {
                $provided['vat_rate_code'] = $this->vatRateCode($record->get('vat_rate'));

                continue;
            }

            $provided[$column] = match ($column) {
                'sku', 'name' => $normalized[$column],
                'description' => $normalized['description'],
                'type' => is_string($record->get('type')) ? mb_strtolower(trim((string) $record->get('type'))) : null,
                'active' => is_bool($record->get('active')) ? $record->get('active') : null,
                'category' => $this->lookupName($record->get('category')),
                'brand' => $this->lookupName($record->get('brand')),
                'unit', 'barcode', 'secondary_barcodes', 'sale_price_net', 'sale_price_gross', 'purchase_price_net' => $normalized[$column] ?? null,
            };
        }

        return $provided;
    }

    private function lookupName(mixed $value): ?string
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
        $merged = array_replace(['sku' => null, 'name' => null, 'type' => null, 'description' => null, 'active' => null, 'category_id' => null, 'brand_id' => null], $provided);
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
            'brand_id' => $product->brand_id,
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
            }, $this->reportedField(explode('.', (string) $field)[0]));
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
            if (! array_key_exists($field, $merged)) {
                continue;
            }

            if (in_array($field, self::COMMERCIAL, true)) {
                if ($this->commercialChanged($existing, $field, $merged[$field])) {
                    $changed[] = $field;
                }

                continue;
            }

            if (array_key_exists($field, $current) && $merged[$field] !== $current[$field]) {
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
        return array_map($this->reportedField(...), $fields);
    }

    private function reportedField(string $field): string
    {
        return match ($field) {
            'category_id' => 'category',
            'brand_id' => 'brand',
            'vat_rate_code' => 'vat_rate',
            default => $field,
        };
    }

    private function commercialChanged(Product $existing, string $field, mixed $value): bool
    {
        $existing->loadMissing('barcodes');

        return match ($field) {
            'unit' => $value !== $existing->unit,
            'barcode' => (is_string($value) ? (BarcodeNormalizer::canonical($value) ?? $value) : null) !== $existing->primaryBarcode(),
            'secondary_barcodes' => $this->barcodeKeys($value) !== $this->barcodeKeys($existing->secondaryBarcodes()),
            'sale_price_net', 'sale_price_gross', 'purchase_price_net' => ($value === null ? null : $this->pricing->minor((string) $value, $existing->price_currency)) !== $existing->{$field},
            default => $value !== $existing->vat_rate_code,
        };
    }

    /**
     * @return list<string>
     */
    private function barcodeKeys(mixed $values): array
    {
        $keys = [];

        foreach (is_array($values) ? $values : [] as $value) {
            $canonical = is_string($value) ? BarcodeNormalizer::canonical($value) : null;
            $keys[] = $canonical === null ? (string) $value : BarcodeNormalizer::key($canonical);
        }

        sort($keys);

        return $keys;
    }

    /**
     * @param  array<string, mixed>  $merged
     * @return list<ImportIssue>
     */
    private function commercialIssues(array $merged, ?Product $existing): array
    {
        $issues = [];

        foreach ($this->checks->check(array_intersect_key($merged, array_flip(self::COMMERCIAL)), $existing) as $issue) {
            $issues[] = new ImportIssue($issue->code, $this->reportedField($issue->field), $issue->warning ? ImportSeverity::Warning : ImportSeverity::Error);
        }

        return $issues;
    }

    /**
     * @param  array<string, mixed>  $merged
     * @return list<ImportIssue>
     */
    private function fileBarcodeIssues(array $merged, ImportContext $context, string $rowKey): array
    {
        if ($context->mode === ImportMode::Apply) {
            return [];
        }

        $bucket = $context->runId.':'.$context->mode->value;

        if ($bucket !== $this->fileBucket) {
            $this->fileBucket = $bucket;
            $this->fileBarcodes = [];
        }

        $keys = [];

        foreach ([$merged['barcode'] ?? null, ...(is_array($merged['secondary_barcodes'] ?? null) ? $merged['secondary_barcodes'] : [])] as $value) {
            $canonical = is_string($value) ? BarcodeNormalizer::canonical($value) : null;

            if ($canonical !== null) {
                $keys[] = BarcodeNormalizer::key($canonical);
            }
        }

        foreach ($keys as $key) {
            if (isset($this->fileBarcodes[$key]) && $this->fileBarcodes[$key] !== $rowKey) {
                return [new ImportIssue('duplicate_barcode_in_file', 'barcode')];
            }
        }

        foreach ($keys as $key) {
            $this->fileBarcodes[$key] = $rowKey;
        }

        return [];
    }

    private function vatRateCode(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = str_replace([' ', '%'], '', ProductInputNormalizer::skuKey($value));

        if ($text === '') {
            return null;
        }

        if (isset(self::VAT_ALIASES[$text])) {
            return self::VAT_ALIASES[$text];
        }

        if (preg_match('/^\d{1,3}([.,]\d{1,2})?$/', $text) === 1) {
            $basisPoints = (int) round(((float) str_replace(',', '.', $text)) * 100);

            foreach ($this->pricing->rates() as $rate) {
                if ($rate->rateBasisPoints === $basisPoints && in_array($rate->treatment, [VatTreatment::Standard, VatTreatment::Reduced, VatTreatment::ZeroRated], true)) {
                    return $rate->code;
                }
            }
        }

        return $text;
    }

    /**
     * @param  array<string, mixed>  $merged
     * @return array{sku: string, name: string, type: ProductType, category_id?: int|null, brand_id?: int|null, description?: string|null, active?: bool, unit?: string|null, barcode?: string|null, secondary_barcodes?: list<string>|null, sale_price_net?: string|null, sale_price_gross?: string|null, purchase_price_net?: string|null, vat_rate_code?: string|null}
     */
    private function attributesForWriter(array $merged): array
    {
        /** @var array{sku: string, name: string, type: string, category_id?: int|null, brand_id?: int|null, description?: string|null, active?: bool, unit?: string|null, barcode?: string|null, secondary_barcodes?: list<string>|null, sale_price_net?: string|null, sale_price_gross?: string|null, purchase_price_net?: string|null, vat_rate_code?: string|null} $merged */
        return [...$merged, 'type' => ProductType::from($merged['type'])];
    }

    private function lookupByBarcode(string $canonical, bool $lock): ?Product
    {
        $productId = ProductBarcode::query()->where('barcode_key', BarcodeNormalizer::key($canonical))->value('product_id');

        if ($productId === null) {
            return null;
        }

        $query = Product::query()->withTrashed()->with('barcodes')->whereKey($productId);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    private function lookup(string $sku, bool $lock): ?Product
    {
        $query = Product::query()->withTrashed()->with('barcodes')->where('sku', $sku)->orderBy('id');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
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
