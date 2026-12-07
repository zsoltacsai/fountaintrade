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
use FountainTrade\Core\Contracts\Import\ImportOption;
use FountainTrade\Core\Contracts\Import\ImportOutcome;
use FountainTrade\Core\Contracts\Import\ImportPlan;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use FountainTrade\Core\Contracts\Import\ImportResult;
use FountainTrade\Core\Contracts\Import\ImportSeverity;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Core\Contracts\Import\RevertResult;
use FountainTrade\Inventory\Contracts\InactiveLocation;
use FountainTrade\Inventory\Contracts\InsufficientStock;
use FountainTrade\Inventory\Contracts\InvalidStockMovement;
use FountainTrade\Inventory\Contracts\ProductNotInCatalog;
use FountainTrade\Inventory\Contracts\StockLedger;
use FountainTrade\Inventory\Contracts\StockMovementInput;
use FountainTrade\Inventory\Contracts\StockMovementReason;
use FountainTrade\Inventory\Contracts\StockQuantityOverflow;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Services\Quantity;
use Illuminate\Support\Facades\DB;

final readonly class StockImportTarget implements ImportTarget
{
    public const array MESSAGE_KEYS = [
        'target' => 'inventory::import.target',
        'unknown_product' => 'inventory::import.issues.unknown_product',
        'unknown_location' => 'inventory::import.issues.unknown_location',
        'ambiguous_location' => 'inventory::import.issues.ambiguous_location',
        'location_required' => 'inventory::import.issues.location_required',
        'location_inactive' => 'inventory::import.issues.location_inactive',
        'quantity_negative' => 'inventory::import.issues.quantity_negative',
        'quantity_precision' => 'inventory::import.issues.quantity_precision',
        'quantity_too_large' => 'inventory::import.issues.quantity_too_large',
        'quantity_separator_ambiguous' => 'inventory::import.issues.quantity_separator_ambiguous',
        'default_location_used' => 'inventory::import.issues.default_location_used',
        'product_inactive' => 'inventory::import.issues.product_inactive',
        'stock_already_present' => 'inventory::import.issues.stock_already_present',
        'stock_reconciled' => 'inventory::import.issues.stock_reconciled',
    ];

    public function __construct(
        private ProductCatalog $products,
        private StockLedger $ledger,
    ) {}

    public function key(): string
    {
        return 'stock';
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
        return 'import.stock';
    }

    public function fields(): array
    {
        return [
            new ImportField('sku', 'inventory::import.fields.sku', maxLength: 64, aliases: ['sku', 'cikkszam', 'cikk szam', 'termekkod', 'termek kod', 'cikkkod', 'cikk kod', 'kod', 'azonosito', 'item code', 'item number', 'product code', 'article number'], isKey: true),
            new ImportField('barcode', 'inventory::import.fields.barcode', maxLength: 64, aliases: ['barcode', 'ean', 'ean13', 'ean 13', 'gtin', 'upc', 'vonalkod', 'vonalkod 1', 'elsodleges vonalkod'], isKey: true),
            new ImportField('location', 'inventory::import.fields.location', maxLength: 255, aliases: ['location', 'warehouse', 'store', 'site', 'raktar', 'raktar kod', 'raktar neve', 'telephely', 'telephely kod', 'telephely neve', 'bolt', 'hely'], isKey: true),
            new ImportField('quantity', 'inventory::import.fields.quantity', required: true, maxLength: 32, aliases: ['quantity', 'qty', 'stock', 'on hand', 'opening stock', 'opening quantity', 'mennyiseg', 'keszlet', 'keszlet mennyiseg', 'nyito keszlet', 'induloi keszlet', 'kezdo keszlet', 'darab', 'db']),
        ];
    }

    public function options(): array
    {
        return [
            new ImportOption(
                'existing_stock',
                'inventory::import.options.existing_stock',
                ['keep', 'reconcile'],
                'keep',
                'inventory::import.options.existing_stock_help',
                [
                    'keep' => 'inventory::import.options.values.keep',
                    'reconcile' => 'inventory::import.options.values.reconcile',
                ],
            ),
            $this->locationOption(),
        ];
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
            changedFields: in_array($resolution->action, [ImportAction::Create, ImportAction::Update], true) ? ['quantity'] : [],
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

    private function write(StockResolution $resolution, ImportContext $context): ImportResult
    {
        $outcome = $resolution->action === ImportAction::Create ? ImportOutcome::Created : ImportOutcome::Updated;

        try {
            $this->ledger->record(new StockMovementInput(
                locationId: (int) $resolution->locationId,
                productId: (int) $resolution->productId,
                quantity: Quantity::fromMillis($resolution->deltaMillis),
                reason: StockMovementReason::Adjustment,
                note: 'Opening stock import #'.$context->runId,
                actorId: $context->actorId,
                importRunId: $context->runId,
            ));
        } catch (InactiveLocation) {
            return $this->rejected($resolution, 'location_inactive', 'location');
        } catch (ProductNotInCatalog) {
            return $this->rejected($resolution, 'unknown_product', 'sku');
        } catch (InsufficientStock|InvalidStockMovement) {
            return $this->rejected($resolution, 'invalid_value', 'quantity');
        } catch (StockQuantityOverflow) {
            return $this->rejected($resolution, 'quantity_too_large', 'quantity');
        }

        $before = ['location_id' => (int) $resolution->locationId, 'delta_millis' => $resolution->deltaMillis];
        $change = new ImportChange($outcome, (int) $resolution->productId, $before, ImportChange::fingerprint([...$before, 'product_id' => (int) $resolution->productId]));

        return new ImportResult($outcome, $resolution->productId, $resolution->issues, $resolution->key, $change);
    }

    public function revert(ImportChange $change, ImportContext $context): RevertResult
    {
        $locationId = $change->before['location_id'] ?? null;
        $delta = $change->before['delta_millis'] ?? null;
        $productId = (int) $change->entityId;

        if (! is_int($locationId) || ! is_int($delta) || $delta === 0) {
            return RevertResult::skipped('record_missing');
        }

        if (! $change->matches(ImportChange::fingerprint(['location_id' => $locationId, 'delta_millis' => $delta, 'product_id' => $productId]))) {
            return RevertResult::skipped('modified_since_import');
        }

        return DB::transaction(function () use ($locationId, $delta, $productId, $context): RevertResult {
            $location = Location::query()->whereKey($locationId)->lockForUpdate()->first();

            if ($location === null) {
                return RevertResult::skipped('record_missing');
            }

            try {
                $this->ledger->record(new StockMovementInput(
                    locationId: $locationId,
                    productId: $productId,
                    quantity: Quantity::fromMillis(-$delta),
                    reason: StockMovementReason::Adjustment,
                    note: 'Revert of stock import #'.$context->runId,
                    actorId: $context->actorId,
                    importRunId: $context->runId,
                ));
            } catch (InsufficientStock) {
                return RevertResult::skipped('insufficient_stock');
            } catch (InactiveLocation) {
                return RevertResult::skipped('location_inactive');
            } catch (ProductNotInCatalog) {
                return RevertResult::skipped('record_missing');
            } catch (InvalidStockMovement|StockQuantityOverflow) {
                return RevertResult::skipped('invalid_movement');
            }

            return RevertResult::reverted();
        });
    }

    private function rejected(StockResolution $resolution, string $code, string $field): ImportResult
    {
        return new ImportResult(ImportOutcome::Failed, $resolution->productId, [new ImportIssue($code, $field)], $resolution->key);
    }

    private function resolve(ImportRecord $record, ImportContext $context, bool $lock): StockResolution
    {
        $issues = [];
        $sku = $this->text($record->get('sku'));
        $barcode = $this->text($record->get('barcode'));
        $rawQuantity = $this->text($record->get('quantity'));
        $rawLocation = $this->text($record->get('location'));

        $product = null;
        $location = null;
        $quantity = null;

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

        if ($rawQuantity === '') {
            $issues[] = new ImportIssue('required_missing', 'quantity');
        } else {
            $parsed = QuantityParser::parse($rawQuantity);

            if ($parsed->error !== null) {
                $issues[] = new ImportIssue($parsed->error, 'quantity');
            } else {
                $quantity = (int) $parsed->millis;

                if ($parsed->separatorAmbiguous) {
                    $issues[] = new ImportIssue('quantity_separator_ambiguous', 'quantity', ImportSeverity::Warning);
                }
            }
        }

        $locationIssue = $this->resolveLocation($rawLocation, $context, $lock, $location);

        if ($locationIssue !== null) {
            $issues[] = $locationIssue;
        }

        if ($product === null || $location === null || $quantity === null || $this->hasErrors($issues)) {
            return StockResolution::invalid($issues, $product?->id, $location?->id, $this->keyOf($product, $location));
        }

        if ($rawLocation === '' && $this->chosenLocationId($context) === null) {
            $issues[] = new ImportIssue('default_location_used', 'location', ImportSeverity::Warning);
        }

        if (! $product->active) {
            $issues[] = new ImportIssue('product_inactive', 'sku', ImportSeverity::Warning);
        }

        return $this->decide($product, $location, $quantity, $context, $issues);
    }

    /**
     * @param  list<ImportIssue>  $issues
     */
    private function decide(ProductData $product, Location $location, int $target, ImportContext $context, array $issues): StockResolution
    {
        $key = $this->keyOf($product, $location);
        $level = $this->ledger->level($location->id, $product->id);
        $current = $level === null ? 0 : Quantity::toMillis($level->quantity);
        $started = $level !== null || $this->ledger->history($location->id, $product->id, 1) !== [];

        if ($target === $current) {
            return new StockResolution(ImportAction::Unchanged, $product->id, $location->id, $key, $issues);
        }

        if (! $started) {
            return new StockResolution(ImportAction::Create, $product->id, $location->id, $key, $issues, $target);
        }

        if (! $this->reconciles($context)) {
            return new StockResolution(ImportAction::Skip, $product->id, $location->id, $key, [...$issues, new ImportIssue('stock_already_present', 'quantity', ImportSeverity::Warning)]);
        }

        return new StockResolution(ImportAction::Update, $product->id, $location->id, $key, [...$issues, new ImportIssue('stock_reconciled', 'quantity', ImportSeverity::Warning)], $target - $current);
    }

    private function reconciles(ImportContext $context): bool
    {
        return $context->option('existing_stock', 'keep') === 'reconcile' && $context->option('on_existing', 'update') !== 'skip';
    }

    private function resolveLocation(string $raw, ImportContext $context, bool $lock, ?Location &$location): ?ImportIssue
    {
        $chosen = $this->chosenLocationId($context);

        if ($raw === '' && $chosen !== null) {
            $location = Location::query()->find($chosen);

            if ($location === null) {
                return new ImportIssue('unknown_location', 'location');
            }
        } elseif ($raw === '') {
            $active = Location::query()->where('active', true)->orderBy('id')->limit(2)->get();

            if ($active->count() !== 1) {
                return new ImportIssue('location_required', 'location');
            }

            $location = $active->first();
        } else {
            $matches = Location::query()->where('code', $raw)->limit(2)->get();

            if ($matches->isEmpty()) {
                $matches = Location::query()->where('name', $raw)->orderBy('id')->limit(2)->get();
            }

            if ($matches->isEmpty()) {
                return new ImportIssue('unknown_location', 'location');
            }

            if ($matches->count() > 1) {
                return new ImportIssue('ambiguous_location', 'location');
            }

            $location = $matches->first();
        }

        if ($lock && $location !== null) {
            $location = Location::query()->whereKey($location->id)->lockForUpdate()->first();

            if ($location === null) {
                return new ImportIssue('unknown_location', 'location');
            }
        }

        if ($location !== null && ! $location->active) {
            return new ImportIssue('location_inactive', 'location');
        }

        return null;
    }

    private function chosenLocationId(ImportContext $context): ?int
    {
        $value = $context->option('default_location', '');

        return ctype_digit($value) && $value !== '0' ? (int) $value : null;
    }

    private function locationOption(): ImportOption
    {
        $labels = ['' => 'inventory::import.options.values.no_default_location'];
        $values = [''];

        foreach (Location::query()->where('active', true)->orderBy('name')->orderBy('id')->limit(100)->get(['id', 'name']) as $location) {
            $values[] = (string) $location->id;
            $labels[(string) $location->id] = $location->name;
        }

        /** @var array<string, string> $labels */
        return new ImportOption(
            'default_location',
            'inventory::import.options.default_location',
            $values,
            '',
            'inventory::import.options.default_location_help',
            $labels,
        );
    }

    private function keyOf(?ProductData $product, ?Location $location): ?string
    {
        return $product === null || $location === null ? null : 'stock:'.$location->id.':'.$product->id;
    }

    /**
     * @param  list<ImportIssue>  $issues
     */
    private function hasErrors(array $issues): bool
    {
        return array_any($issues, static fn (ImportIssue $issue): bool => $issue->isError());
    }

    private function text(mixed $value): string
    {
        if (is_string($value)) {
            return trim($value);
        }

        return is_int($value) || is_float($value) ? (string) $value : '';
    }
}
