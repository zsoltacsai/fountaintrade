<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Import;

use App\Models\User;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Catalog\Contracts\ProductData;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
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
use FountainTrade\Manufacturing\Contracts\BomFulfilment;
use FountainTrade\Manufacturing\Contracts\BomStatus;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Models\BomLine;
use FountainTrade\Manufacturing\Services\BomInput;
use FountainTrade\Manufacturing\Services\BomLineInput;
use FountainTrade\Manufacturing\Services\BomWriter;
use FountainTrade\Manufacturing\Support\ModuleGate;
use FountainTrade\Manufacturing\Support\Quantity;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final readonly class BomImportTarget implements ImportTarget
{
    public const string FLAG = 'import.boms';

    public const array MESSAGE_KEYS = [
        'target' => 'manufacturing::import.target',
        'unknown_product' => 'manufacturing::import.issues.unknown_product',
        'product_archived' => 'manufacturing::import.issues.product_archived',
        'self_component' => 'manufacturing::import.issues.self_component',
        'quantity_not_positive' => 'manufacturing::import.issues.quantity_not_positive',
        'quantity_precision' => 'manufacturing::import.issues.quantity_precision',
        'quantity_too_large' => 'manufacturing::import.issues.quantity_too_large',
        'loss_out_of_range' => 'manufacturing::import.issues.loss_out_of_range',
        'draft_exists' => 'manufacturing::import.issues.draft_exists',
        'output_quantity_mismatch' => 'manufacturing::import.issues.output_quantity_mismatch',
        'component_already_listed' => 'manufacturing::import.issues.component_already_listed',
        'new_version_of_active' => 'manufacturing::import.issues.new_version_of_active',
        'import_unavailable' => 'manufacturing::import.issues.import_unavailable',
        'import_not_permitted' => 'manufacturing::import.issues.import_not_permitted',
    ];

    public function __construct(private ProductCatalog $products,
        private BomWriter $writer,
        private ModuleGate $gate,
        private Entitlements $entitlements,
        private TenantPermissions $permissions,
    ) {}

    public function key(): string
    {
        return 'boms';
    }

    public function module(): string
    {
        return 'manufacturing';
    }

    public function requiredPermission(): string
    {
        return 'manufacturing.boms.manage';
    }

    public function featureFlag(): string
    {
        return self::FLAG;
    }

    public function fields(): array
    {
        return [
            new ImportField('output_sku', 'manufacturing::import.fields.output_sku', required: true, maxLength: 64, aliases: ['output sku', 'output', 'finished good', 'finished product', 'product sku', 'parent sku', 'parent', 'kimeno cikkszam', 'kimeno termek', 'keszarucikkszam', 'keszaru cikkszam', 'fo cikkszam', 'termek cikkszam'], isKey: true),
            new ImportField('output_quantity', 'manufacturing::import.fields.output_quantity', maxLength: 32, aliases: ['output quantity', 'output qty', 'batch size', 'yield', 'tetelmeret', 'kimeno mennyiseg', 'receptmennyiseg', 'gyartando mennyiseg']),
            new ImportField('component_sku', 'manufacturing::import.fields.component_sku', required: true, maxLength: 64, aliases: ['component sku', 'component', 'ingredient sku', 'ingredient', 'child sku', 'child', 'komponens cikkszam', 'komponens', 'alapanyag cikkszam', 'alapanyag', 'osszetevo cikkszam', 'osszetevo'], isKey: true),
            new ImportField('quantity', 'manufacturing::import.fields.quantity', required: true, maxLength: 32, aliases: ['quantity', 'qty', 'component quantity', 'amount', 'mennyiseg', 'komponens mennyiseg', 'alapanyag mennyiseg', 'felhasznalt mennyiseg']),
            new ImportField('loss_percent', 'manufacturing::import.fields.loss_percent', maxLength: 16, aliases: ['loss', 'loss percent', 'waste', 'waste percent', 'scrap', 'scrap percent', 'veszteseg', 'veszteseg szazalek', 'selejt', 'selejt szazalek', 'fire']),
        ];
    }

    public function options(): array
    {
        return [
            new ImportOption(
                'fulfilment',
                'manufacturing::import.options.fulfilment',
                [BomFulfilment::MakeToStock->value, BomFulfilment::AssembleOnSale->value],
                BomFulfilment::MakeToStock->value,
                'manufacturing::import.options.fulfilment_help',
                [
                    BomFulfilment::MakeToStock->value => 'manufacturing::import.options.values.make_to_stock',
                    BomFulfilment::AssembleOnSale->value => 'manufacturing::import.options.values.assemble_on_sale',
                ],
            ),
        ];
    }

    public function naturalKeys(): array
    {
        return [['output_sku', 'component_sku']];
    }

    public function plan(ImportRecord $record, ImportContext $context): ImportPlan
    {
        $denied = $this->denial($context);

        if ($denied !== null) {
            return new ImportPlan(ImportAction::Invalid, issues: [$denied]);
        }

        $row = $this->resolve($record, $context, false);

        return new ImportPlan($row->action, $row->bomId, $row->action === ImportAction::Create ? ['component'] : [], $row->issues, $row->key);
    }

    public function apply(ImportRecord $record, ImportContext $context): ImportResult
    {
        $denied = $this->denial($context);

        if ($denied !== null) {
            return new ImportResult(ImportOutcome::Failed, issues: [$denied]);
        }

        return $this->asActor($context, fn (): ImportResult => DB::transaction(function () use ($record, $context): ImportResult {
            $row = $this->resolve($record, $context, true);

            return match ($row->action) {
                ImportAction::Invalid => new ImportResult(ImportOutcome::Failed, $row->bomId, $row->issues, $row->key),
                ImportAction::Skip => new ImportResult(ImportOutcome::Skipped, $row->bomId, $row->issues, $row->key),
                ImportAction::Unchanged => new ImportResult(ImportOutcome::Unchanged, $row->bomId, $row->issues, $row->key),
                ImportAction::Create, ImportAction::Update => $this->write($row, $context),
            };
        }));
    }

    public function revert(ImportChange $change, ImportContext $context): RevertResult
    {
        if ($this->denial($context) !== null) {
            return RevertResult::skipped('not_permitted');
        }

        $componentId = $change->before['component_product_id'] ?? null;
        $created = ($change->before['created_bom'] ?? false) === true;

        if (! is_int($componentId)) {
            return RevertResult::skipped('record_missing');
        }

        return $this->asActor($context, fn (): RevertResult => DB::transaction(function () use ($change, $componentId, $created, $context): RevertResult {
            $bom = Bom::query()->whereKey((int) $change->entityId)->lockForUpdate()->first();

            if ($bom === null) {
                return RevertResult::skipped('record_missing');
            }

            $line = BomLine::query()->where('bom_id', $bom->id)->where('component_product_id', $componentId)->first();

            if ($line === null) {
                return RevertResult::skipped('record_missing');
            }

            if ($bom->status !== BomStatus::Draft || ! $change->matches($this->fingerprint($bom->id, $line->component_product_id, Quantity::toMillis($line->quantity), $line->loss_basis_points))) {
                return RevertResult::skipped('modified_since_import');
            }

            $this->writer->removeLine($bom, $line->id, $created, $context->actorId);

            return RevertResult::reverted();
        }));
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function asActor(ImportContext $context, callable $callback): mixed
    {
        $user = $context->actorId === null ? null : User::query()->find($context->actorId);
        $guard = Auth::guard();
        $previous = $guard->user();

        if ($user !== null) {
            $guard->setUser($user);
        }

        try {
            return $callback();
        } finally {
            if ($previous !== null) {
                $guard->setUser($previous);
            } else {
                $guard->forgetUser();
            }
        }
    }

    private function denial(ImportContext $context): ?ImportIssue
    {
        if (! $this->gate->enabled(self::FLAG) || ! $this->entitlements->hasModule('import')) {
            return new ImportIssue('import_unavailable', 'output_sku');
        }

        $user = $context->actorId === null ? null : User::query()->find($context->actorId);

        if ($user === null || ! $this->permissions->allows($user, $this->requiredPermission())) {
            return new ImportIssue('import_not_permitted', 'output_sku');
        }

        return null;
    }

    private function write(BomImportRow $row, ImportContext $context): ImportResult
    {
        $line = new BomLineInput((int) $row->componentId, Quantity::fromMillis((int) $row->quantityMillis), (int) $row->lossBasisPoints);

        try {
            if ($row->draft === null) {
                $bom = $this->writer->create(new BomInput((int) $row->outputId, Quantity::fromMillis((int) $row->outputMillis), $this->fulfilment($context), lines: [$line]), $context->actorId, $context->runId);
                $outcome = ImportOutcome::Created;
            } else {
                $bom = $row->draft;
                $this->writer->appendLine($bom, $line, $context->actorId);
                $outcome = ImportOutcome::Updated;
            }
        } catch (InvalidProduction $exception) {
            return new ImportResult(ImportOutcome::Failed, $row->bomId, [new ImportIssue($this->codeFor($exception), 'component_sku')], $row->key);
        }

        $before = ['component_product_id' => (int) $row->componentId, 'created_bom' => $outcome === ImportOutcome::Created];
        $change = new ImportChange($outcome, $bom->id, $before, $this->fingerprint($bom->id, (int) $row->componentId, (int) $row->quantityMillis, (int) $row->lossBasisPoints));

        return new ImportResult($outcome, $bom->id, $row->issues, $row->key, $change);
    }

    private function resolve(ImportRecord $record, ImportContext $context, bool $lock): BomImportRow
    {
        $issues = [];
        $outputSku = $this->text($record->get('output_sku'));
        $componentSku = $this->text($record->get('component_sku'));
        $output = $this->product($outputSku, 'output_sku', $issues);
        $component = $this->product($componentSku, 'component_sku', $issues);

        $outputMillis = $this->millis($this->text($record->get('output_quantity')), 'output_quantity', 3, true, $issues, 1000);
        $quantityMillis = $this->millis($this->text($record->get('quantity')), 'quantity', 3, false, $issues, null);
        $loss = $this->loss($this->text($record->get('loss_percent')), $issues);

        if ($output !== null && $component !== null && $output->id === $component->id) {
            $issues[] = new ImportIssue('self_component', 'component_sku');
        }

        $key = $output === null || $component === null ? null : 'bom:'.$output->id.':'.$component->id;

        if ($output === null || $component === null || $outputMillis === null || $quantityMillis === null || $loss === null || $this->hasErrors($issues)) {
            return BomImportRow::invalid($issues, $output?->id, $component?->id, $key);
        }

        $query = Bom::query()->where('product_id', $output->id);
        $drafts = ($lock ? (clone $query)->lockForUpdate() : clone $query)->where('status', BomStatus::Draft)->get();
        $draft = $drafts->first();

        if ($draft !== null && $draft->import_run_id !== $context->runId) {
            return BomImportRow::invalid([...$issues, new ImportIssue('draft_exists', 'output_sku')], $output->id, $component->id, $key);
        }

        if ($draft === null && Bom::query()->where('product_id', $output->id)->where('status', BomStatus::Active)->exists()) {
            $issues[] = new ImportIssue('new_version_of_active', 'output_sku', ImportSeverity::Warning);
        }

        if ($draft !== null) {
            if (Quantity::toMillis($draft->output_quantity) !== $outputMillis) {
                return BomImportRow::invalid([...$issues, new ImportIssue('output_quantity_mismatch', 'output_quantity')], $output->id, $component->id, $key, $draft);
            }

            $existing = BomLine::query()->where('bom_id', $draft->id)->where('component_product_id', $component->id)->first();

            if ($existing !== null) {
                $same = Quantity::toMillis($existing->quantity) === $quantityMillis && $existing->loss_basis_points === $loss;

                return new BomImportRow($same ? ImportAction::Unchanged : ImportAction::Skip, $output->id, $component->id, $key, [...$issues, new ImportIssue('component_already_listed', 'component_sku', ImportSeverity::Warning)], $outputMillis, $quantityMillis, $loss, $draft);
            }
        }

        return new BomImportRow(ImportAction::Create, $output->id, $component->id, $key, $issues, $outputMillis, $quantityMillis, $loss, $draft);
    }

    /**
     * @param  list<ImportIssue>  $issues
     */
    private function product(string $sku, string $field, array &$issues): ?ProductData
    {
        if ($sku === '') {
            $issues[] = new ImportIssue('required_missing', $field);

            return null;
        }

        $product = $this->products->findBySku($sku);

        if ($product === null) {
            $issues[] = new ImportIssue('unknown_product', $field);

            return null;
        }

        if ($product->archived) {
            $issues[] = new ImportIssue('product_archived', $field);
        }

        return $product;
    }

    /**
     * @param  list<ImportIssue>  $issues
     */
    private function millis(string $raw, string $field, int $scale, bool $optional, array &$issues, ?int $default): ?int
    {
        if ($raw === '') {
            if ($optional) {
                return $default;
            }

            $issues[] = new ImportIssue('required_missing', $field);

            return null;
        }

        $parsed = DecimalParser::parse($raw, $scale);

        if ($parsed->scaled === null) {
            $issues[] = new ImportIssue((string) $parsed->error, $field);

            return null;
        }

        if ($parsed->scaled <= 0) {
            $issues[] = new ImportIssue('quantity_not_positive', $field);

            return null;
        }

        return $parsed->scaled;
    }

    /**
     * @param  list<ImportIssue>  $issues
     */
    private function loss(string $raw, array &$issues): ?int
    {
        if ($raw === '') {
            return 0;
        }

        $parsed = DecimalParser::parse(rtrim($raw, '%'), 2);

        if ($parsed->scaled === null) {
            $issues[] = new ImportIssue((string) $parsed->error, 'loss_percent');

            return null;
        }

        if ($parsed->scaled > 9999) {
            $issues[] = new ImportIssue('loss_out_of_range', 'loss_percent');

            return null;
        }

        return $parsed->scaled;
    }

    private function fulfilment(ImportContext $context): BomFulfilment
    {
        return BomFulfilment::tryFrom($context->option('fulfilment', BomFulfilment::MakeToStock->value)) ?? BomFulfilment::MakeToStock;
    }

    private function codeFor(InvalidProduction $exception): string
    {
        return match ($exception->reason) {
            'draft_exists' => 'draft_exists',
            'self_component' => 'self_component',
            'inactive_product' => 'product_archived',
            'unknown_product' => 'unknown_product',
            default => 'invalid_value',
        };
    }

    private function fingerprint(int $bomId, int $componentId, int $quantityMillis, int $lossBasisPoints): string
    {
        return ImportChange::fingerprint(['bom_id' => $bomId, 'component_product_id' => $componentId, 'quantity_millis' => $quantityMillis, 'loss_basis_points' => $lossBasisPoints]);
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
