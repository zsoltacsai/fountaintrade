<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Services;

use FountainTrade\Catalog\Contracts\PriceChangeSource;
use FountainTrade\Catalog\Contracts\ProductType;
use FountainTrade\Catalog\Events\ProductCreated;
use FountainTrade\Catalog\Events\ProductPriceChanged;
use FountainTrade\Catalog\Events\ProductUpdated;
use FountainTrade\Catalog\Models\Product;
use FountainTrade\Catalog\Models\ProductBarcode;
use FountainTrade\Catalog\Models\ProductPriceChange;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final readonly class ProductWriter
{
    public function __construct(private ProductPricing $pricing) {}

    /**
     * @param  array{sku: string, name: string, type: ProductType, category_id?: int|null, brand_id?: int|null, description?: string|null, active?: bool, unit?: string|null, barcode?: string|null, secondary_barcodes?: list<string>|null, sale_price_net?: string|null, sale_price_gross?: string|null, purchase_price_net?: string|null, vat_rate_code?: string|null}  $attributes
     */
    public function create(array $attributes, ?int $actorId, ?int $importRunId = null): Product
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $attributes, $actorId, $importRunId): Product {
            $product = new Product([
                'sku' => $attributes['sku'],
                'name' => $attributes['name'],
                'type' => $attributes['type'],
                'category_id' => $attributes['category_id'] ?? null,
                'brand_id' => $attributes['brand_id'] ?? null,
                'description' => $attributes['description'] ?? null,
                'active' => $attributes['active'] ?? true,
            ]);

            $this->fillCommercial($product, $attributes, null);
            $product->save();
            $this->syncBarcodes($product, $attributes);
            $this->recordPriceChange($product, true, $importRunId === null ? PriceChangeSource::Manual : PriceChangeSource::Import, $actorId, $importRunId);

            $event = new ProductCreated(
                tenantId: $product->tenant_id,
                productId: $product->id,
                sku: $product->sku,
                name: $product->name,
                type: $product->type,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
                importRunId: $importRunId,
            );

            $connection->afterCommit(static fn () => event($event));

            return $product;
        });
    }

    /**
     * @param  array{sku: string, name: string, type: ProductType, category_id?: int|null, brand_id?: int|null, description?: string|null, active?: bool, unit?: string|null, barcode?: string|null, secondary_barcodes?: list<string>|null, sale_price_net?: string|null, sale_price_gross?: string|null, purchase_price_net?: string|null, vat_rate_code?: string|null}  $attributes
     */
    public function update(Product $product, array $attributes, ?int $actorId, ?int $importRunId = null): Product
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $product, $attributes, $actorId, $importRunId): Product {
            $product->fill([
                'sku' => $attributes['sku'],
                'name' => $attributes['name'],
                'type' => $attributes['type'],
                'description' => $attributes['description'] ?? null,
            ]);

            if (array_key_exists('category_id', $attributes)) {
                $product->category_id = $attributes['category_id'];
            }

            if (array_key_exists('brand_id', $attributes)) {
                $product->brand_id = $attributes['brand_id'];
            }

            if (array_key_exists('active', $attributes)) {
                $product->active = $attributes['active'];
            }

            $this->fillCommercial($product, $attributes, $product);
            $product->save();
            $this->syncBarcodes($product, $attributes);
            $this->recordPriceChange($product, false, $importRunId === null ? PriceChangeSource::Manual : PriceChangeSource::Import, $actorId, $importRunId);

            $event = new ProductUpdated(
                tenantId: $product->tenant_id,
                productId: $product->id,
                sku: $product->sku,
                name: $product->name,
                type: $product->type,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
                importRunId: $importRunId,
            );

            $connection->afterCommit(static fn () => event($event));

            return $product;
        });
    }

    public function assignBarcode(Product $product, string $barcode, ?int $actorId): Product
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $product, $barcode, $actorId): Product {
            $this->syncBarcodes($product, ['barcode' => $barcode]);

            $event = new ProductUpdated(
                tenantId: $product->tenant_id,
                productId: $product->id,
                sku: $product->sku,
                name: $product->name,
                type: $product->type,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
            );

            $connection->afterCommit(static fn () => event($event));

            return $product;
        });
    }

    /**
     * @param  array<string, scalar|null>  $state
     */
    public function restore(Product $product, array $state, ?int $actorId, ?int $importRunId): Product
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $product, $state, $actorId, $importRunId): Product {
            $product->forceFill([
                'sku' => $state['sku'],
                'name' => $state['name'],
                'type' => ProductType::from((string) $state['type']),
                'description' => $state['description'] ?? null,
                'active' => (bool) ($state['active'] ?? true),
                'category_id' => $state['category_id'] ?? null,
                'brand_id' => $state['brand_id'] ?? null,
                'unit' => $state['unit'] ?? null,
                'price_currency' => $state['price_currency'] ?? null,
                'sale_price_net' => $state['sale_price_net'] ?? null,
                'sale_price_gross' => $state['sale_price_gross'] ?? null,
                'purchase_price_net' => $state['purchase_price_net'] ?? null,
                'vat_rate_code' => $state['vat_rate_code'] ?? null,
            ]);
            $product->save();
            $this->recordPriceChange($product, false, PriceChangeSource::ImportRevert, $actorId, $importRunId);

            $secondary = json_decode((string) ($state['secondary_barcodes'] ?? '[]'), true);
            $this->syncBarcodes($product, ['barcode' => $state['barcode'] ?? null, 'secondary_barcodes' => is_array($secondary) ? $secondary : []]);

            $event = new ProductUpdated(
                tenantId: $product->tenant_id,
                productId: $product->id,
                sku: $product->sku,
                name: $product->name,
                type: $product->type,
                actorId: $actorId,
                occurredAt: now()->toImmutable(),
                importRunId: $importRunId,
            );

            $connection->afterCommit(static fn () => event($event));

            return $product;
        });
    }

    private function recordPriceChange(Product $product, bool $created, PriceChangeSource $source, ?int $actorId, ?int $importRunId): void
    {
        $hasPrice = $product->sale_price_net !== null || $product->sale_price_gross !== null || $product->purchase_price_net !== null;
        $changed = $created
            ? $hasPrice
            : $product->wasChanged(['sale_price_net', 'sale_price_gross', 'purchase_price_net', 'vat_rate_code', 'price_currency']);

        if (! $changed) {
            return;
        }

        ProductPriceChange::query()->create([
            'product_id' => $product->id,
            'price_currency' => $product->price_currency,
            'sale_price_net' => $product->sale_price_net,
            'sale_price_gross' => $product->sale_price_gross,
            'purchase_price_net' => $product->purchase_price_net,
            'vat_rate_code' => $product->vat_rate_code,
            'source' => $source->value,
            'actor_id' => $actorId,
            'import_run_id' => $importRunId,
        ]);

        $event = new ProductPriceChanged(
            tenantId: $product->tenant_id,
            productId: $product->id,
            sku: $product->sku,
            actorId: $actorId,
            occurredAt: now()->toImmutable(),
            importRunId: $importRunId,
        );

        DB::connection()->afterCommit(static fn () => event($event));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function fillCommercial(Product $product, array $attributes, ?Product $existing): void
    {
        if (array_key_exists('unit', $attributes)) {
            $product->unit = $attributes['unit'];
        }

        $pricing = $this->pricing->resolve($attributes, $existing);

        if (! $pricing->touched) {
            return;
        }

        $product->sale_price_net = $pricing->saleNet;
        $product->sale_price_gross = $pricing->saleGross;
        $product->purchase_price_net = $pricing->purchaseNet;
        $product->vat_rate_code = $pricing->vatRateCode;
        $product->price_currency = $pricing->hasPrices() ? $pricing->currencyCode : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function syncBarcodes(Product $product, array $attributes): void
    {
        if (! array_key_exists('barcode', $attributes) && ! array_key_exists('secondary_barcodes', $attributes)) {
            return;
        }

        $product->load('barcodes');
        $before = $product->barcodes->mapWithKeys(static fn (ProductBarcode $row): array => [$row->barcode_key => [$row->barcode, $row->is_primary]])->all();

        $primary = array_key_exists('barcode', $attributes) ? $this->canonical($attributes['barcode']) : $product->primaryBarcode();
        $secondary = array_key_exists('secondary_barcodes', $attributes)
            ? $this->canonicalList($attributes['secondary_barcodes'])
            : $product->secondaryBarcodes();

        if (array_key_exists('barcode', $attributes) && ! array_key_exists('secondary_barcodes', $attributes)) {
            $previous = $product->primaryBarcode();

            if ($primary !== null && $previous !== null && $previous !== $primary) {
                $secondary[] = $previous;
            }
        }

        $desired = [];

        foreach (array_filter([$primary, ...$secondary], is_string(...)) as $barcode) {
            $desired[BarcodeNormalizer::key($barcode)] ??= $barcode;
        }

        if ($primary === null && $desired !== []) {
            $primary = array_values($desired)[0];
        }

        $primaryKey = $primary === null ? null : BarcodeNormalizer::key($primary);
        $current = $product->barcodes->keyBy('barcode_key');

        foreach ($current as $key => $row) {
            if (! array_key_exists($key, $desired)) {
                $row->delete();
            }
        }

        try {
            foreach ($desired as $key => $barcode) {
                $isPrimary = $key === $primaryKey;
                $row = $current->get($key);

                if ($row === null) {
                    ProductBarcode::query()->create([
                        'product_id' => $product->id,
                        'barcode' => $barcode,
                        'barcode_key' => $key,
                        'is_primary' => $isPrimary,
                    ]);
                } elseif ($row->is_primary !== $isPrimary || $row->barcode !== $barcode) {
                    $row->forceFill(['barcode' => $barcode, 'is_primary' => $isPrimary])->save();
                }
            }
        } catch (UniqueConstraintViolationException $exception) {
            throw new ProductBarcodeConflict('barcode_conflict', 0, $exception);
        }

        $product->load('barcodes');

        $after = $product->barcodes->mapWithKeys(static fn (ProductBarcode $row): array => [$row->barcode_key => [$row->barcode, $row->is_primary]])->all();

        if ($before !== $after) {
            $this->markChanged($product);
        }
    }

    private function markChanged(Product $product): void
    {
        $now = $product->freshTimestamp();

        $product->newQuery()->whereKey($product->getKey())->toBase()->update([$product->getUpdatedAtColumn() => $product->fromDateTime($now)]);
        $product->setAttribute($product->getUpdatedAtColumn(), $now);
        $product->syncOriginalAttribute($product->getUpdatedAtColumn());
    }

    private function canonical(mixed $value): ?string
    {
        return is_string($value) ? BarcodeNormalizer::canonical($value) : null;
    }

    /**
     * @return list<string>
     */
    private function canonicalList(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $list = [];

        foreach ($values as $value) {
            $canonical = $this->canonical($value);

            if ($canonical !== null) {
                $list[] = $canonical;
            }
        }

        return $list;
    }
}
