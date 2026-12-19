<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Import;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportChange;
use FountainTrade\Core\Contracts\Import\ImportContext;
use FountainTrade\Core\Contracts\Import\ImportField;
use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Core\Contracts\Import\ImportOutcome;
use FountainTrade\Core\Contracts\Import\ImportPlan;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use FountainTrade\Core\Contracts\Import\ImportResult;
use FountainTrade\Core\Contracts\Import\ImportSeverity;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Core\Contracts\Import\RevertResult;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\LowStockMonitor;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Services\Quantity;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final readonly class StockThresholdImportTarget implements ImportTarget
{
    public const array MESSAGE_KEYS = [
        'target_stock' => 'inventory::import.targets.stock',
        'target_stock_thresholds' => 'inventory::import.targets.stock_thresholds',
        'threshold_already_set' => 'inventory::import.issues.threshold_already_set',
    ];

    public function __construct(
        private ProductCatalog $products,
        private LowStockMonitor $monitor,
        private ImportLocations $locations,
    ) {}

    public function key(): string
    {
        return 'stock_thresholds';
    }

    public function module(): string
    {
        return 'inventory';
    }

    public function requiredPermission(): string
    {
        return 'inventory.stock.manage';
    }

    public function featureFlag(): string
    {
        return 'import.stock-thresholds';
    }

    public function fields(): array
    {
        return [
            new ImportField('sku', 'inventory::import.fields.sku', maxLength: 64, aliases: ['sku', 'cikkszam', 'cikk szam', 'termekkod', 'termek kod', 'cikkkod', 'cikk kod', 'kod', 'azonosito', 'item code', 'item number', 'product code', 'article number'], isKey: true),
            new ImportField('barcode', 'inventory::import.fields.barcode', maxLength: 64, aliases: ['barcode', 'ean', 'ean13', 'ean 13', 'gtin', 'upc', 'vonalkod', 'vonalkod 1', 'elsodleges vonalkod'], isKey: true),
            new ImportField('location', 'inventory::import.fields.location', maxLength: 255, aliases: ['location', 'warehouse', 'store', 'site', 'raktar', 'raktar kod', 'raktar neve', 'telephely', 'telephely kod', 'telephely neve', 'bolt', 'hely'], isKey: true),
            new ImportField('min_quantity', 'inventory::import.fields.min_quantity', required: true, maxLength: 32, aliases: ['min quantity', 'minimum', 'minimum quantity', 'min', 'min stock', 'minimum stock', 'reorder level', 'reorder point', 'minimum keszlet', 'min keszlet', 'minimalis keszlet', 'minimum mennyiseg', 'min mennyiseg', 'minimalis mennyiseg', 'riasztasi szint', 'rendelesi szint', 'biztonsagi keszlet']),
        ];
    }

    public function options(): array
    {
        return [$this->locations->option()];
    }

    public function naturalKeys(): array
    {
        return [['sku', 'location'], ['barcode', 'location']];
    }

    public function plan(ImportRecord $record, ImportContext $context): ImportPlan
    {
        $resolution = $this->resolve($record, $context, false);

        return new ImportPlan(
            action: $resolution->action,
            entityId: $resolution->productId,
            changedFields: in_array($resolution->action, [ImportAction::Create, ImportAction::Update], true) ? ['min_quantity'] : [],
            issues: $resolution->issues,
            key: $resolution->key,
        );
    }

    public function apply(ImportRecord $record, ImportContext $context): ImportResult
    {
        return DB::transaction(function () use ($record, $context): ImportResult {
            $resolution = $this->resolve($record, $context, true);

            return match ($resolution->action) {
                ImportAction::Invalid => new ImportResult(ImportOutcome::Failed, $resolution->productId, $resolution->issues, $resolution->key),
                ImportAction::Skip => new ImportResult(ImportOutcome::Skipped, $resolution->productId, $resolution->issues, $resolution->key),
                ImportAction::Unchanged => new ImportResult(ImportOutcome::Unchanged, $resolution->productId, $resolution->issues, $resolution->key),
                ImportAction::Create, ImportAction::Update => $this->write($resolution, $context),
            };
        });
    }

    public function revert(ImportChange $change, ImportContext $context): RevertResult
    {
        $locationId = $change->before['location_id'] ?? null;
        $applied = $change->before['applied_millis'] ?? null;
        $previous = $change->before['previous_millis'] ?? null;
        $productId = (int) $change->entityId;

        if (! is_int($locationId) || ! is_int($applied) || ($previous !== null && ! is_int($previous))) {
            return RevertResult::skipped('record_missing');
        }

        if (! $change->matches(ImportChange::fingerprint(['location_id' => $locationId, 'product_id' => $productId, 'applied_millis' => $applied]))) {
            return RevertResult::skipped('modified_since_import');
        }

        return DB::transaction(function () use ($locationId, $productId, $applied, $previous, $context): RevertResult {
            $location = Location::query()->whereKey($locationId)->lockForUpdate()->first();

            if ($location === null) {
                return RevertResult::skipped('record_missing');
            }

            $current = $this->monitor->threshold($locationId, $productId);

            if ($current === null) {
                return RevertResult::skipped('record_missing');
            }

            if (Quantity::toMillis($current) !== $applied) {
                return RevertResult::skipped('modified_since_import');
            }

            try {
                $this->monitor->setThreshold($locationId, $productId, $previous === null ? null : Quantity::fromMillis($previous), $context->actorId);
            } catch (InactiveLocation) {
                return RevertResult::skipped('location_inactive');
            } catch (ProductNotInCatalog|ModelNotFoundException) {
                return RevertResult::skipped('record_missing');
            } catch (InvalidStockMovement) {
                return RevertResult::skipped('invalid_movement');
            }

            return RevertResult::reverted();
        });
    }

    private function write(ThresholdResolution $resolution, ImportContext $context): ImportResult
    {
        $outcome = $resolution->action === ImportAction::Create ? ImportOutcome::Created : ImportOutcome::Updated;

        try {
            $this->monitor->setThreshold((int) $resolution->locationId, (int) $resolution->productId, Quantity::fromMillis((int) $resolution->targetMillis), $context->actorId);
        } catch (InactiveLocation) {
            return $this->rejected($resolution, 'location_inactive', 'location');
        } catch (ProductNotInCatalog) {
            return $this->rejected($resolution, 'unknown_product', 'sku');
        } catch (InvalidStockMovement) {
            return $this->rejected($resolution, 'invalid_value', 'min_quantity');
        }

        $before = [
            'location_id' => (int) $resolution->locationId,
            'previous_millis' => $resolution->currentMillis,
            'applied_millis' => (int) $resolution->targetMillis,
        ];
        $change = new ImportChange($outcome, (int) $resolution->productId, $before, ImportChange::fingerprint([
            'location_id' => (int) $resolution->locationId,
            'product_id' => (int) $resolution->productId,
            'applied_millis' => (int) $resolution->targetMillis,
        ]));

        return new ImportResult($outcome, $resolution->productId, $resolution->issues, $resolution->key, $change);
    }

    private function rejected(ThresholdResolution $resolution, string $code, string $field): ImportResult
    {
        return new ImportResult(ImportOutcome::Failed, $resolution->productId, [new ImportIssue($code, $field)], $resolution->key);
    }

    private function resolve(ImportRecord $record, ImportContext $context, bool $lock): ThresholdResolution
    {
        $issues = [];
        $sku = $this->text($record->get('sku'));
        $barcode = $this->text($record->get('barcode'));
        $rawMinimum = $this->text($record->get('min_quantity'));
        $rawLocation = $this->text($record->get('location'));

        $product = null;
        $location = null;
        $minimum = null;

        if ($sku === '' && $barcode === '') {
            $issues[] = new ImportIssue('required_missing', 'sku');
        } elseif ($sku !== '') {
            $product = $this->products->findBySku($sku);

            if ($product === null) {
                $issues[] = new ImportIssue('unknown_product', 'sku');
            }
        } else {
            $product = $this->products->findByBarcode($barcode);

            if ($product === null) {
                $issues[] = new ImportIssue('unknown_product', 'barcode');
            }
        }

        if ($rawMinimum === '') {
            $issues[] = new ImportIssue('required_missing', 'min_quantity');
        } else {
            $parsed = QuantityParser::parse($rawMinimum);

            if ($parsed->error !== null) {
                $issues[] = new ImportIssue($parsed->error, 'min_quantity');
            } else {
                $minimum = (int) $parsed->millis;

                if ($parsed->separatorAmbiguous) {
                    $issues[] = new ImportIssue('quantity_separator_ambiguous', 'min_quantity', ImportSeverity::Warning);
                }
            }
        }

        $locationIssue = $this->locations->resolve($rawLocation, $context, $lock, $location);

        if ($locationIssue !== null) {
            $issues[] = $locationIssue;
        }

        $key = $product === null || $location === null ? null : 'threshold:'.$location->id.':'.$product->id;

        if ($product === null || $location === null || $minimum === null || array_any($issues, static fn (ImportIssue $issue): bool => $issue->isError())) {
            return ThresholdResolution::invalid($issues, $product?->id, $location?->id, $key);
        }

        if ($rawLocation === '' && $this->locations->chosenId($context) === null) {
            $issues[] = new ImportIssue('default_location_used', 'location', ImportSeverity::Warning);
        }

        if (! $product->active) {
            $issues[] = new ImportIssue('product_inactive', 'sku', ImportSeverity::Warning);
        }

        return $this->decide($product, $location, $minimum, $context, $issues, (string) $key);
    }

    /**
     * @param  list<ImportIssue>  $issues
     */
    private function decide(ProductData $product, Location $location, int $target, ImportContext $context, array $issues, string $key): ThresholdResolution
    {
        $stored = $this->monitor->threshold($location->id, $product->id);
        $current = $stored === null ? null : Quantity::toMillis($stored);

        if ($current === $target) {
            return new ThresholdResolution(ImportAction::Unchanged, $product->id, $location->id, $key, $issues, $target, $current);
        }

        if ($current === null) {
            return new ThresholdResolution(ImportAction::Create, $product->id, $location->id, $key, $issues, $target, null);
        }

        if ($context->option('on_existing', 'update') === 'skip') {
            return new ThresholdResolution(ImportAction::Skip, $product->id, $location->id, $key, [...$issues, new ImportIssue('threshold_already_set', 'min_quantity', ImportSeverity::Warning)], $target, $current);
        }

        return new ThresholdResolution(ImportAction::Update, $product->id, $location->id, $key, $issues, $target, $current);
    }

    private function text(mixed $value): string
    {
        if (is_string($value)) {
            return trim($value);
        }

        return is_int($value) || is_float($value) ? (string) $value : '';
    }
}
