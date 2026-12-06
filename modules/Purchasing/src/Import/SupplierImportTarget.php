<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Import;

use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportChange;
use FountainTrade\Core\Contracts\Import\ImportContext;
use FountainTrade\Core\Contracts\Import\ImportField;
use FountainTrade\Core\Contracts\Import\ImportFieldType;
use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Core\Contracts\Import\ImportOutcome;
use FountainTrade\Core\Contracts\Import\ImportPlan;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use FountainTrade\Core\Contracts\Import\ImportResult;
use FountainTrade\Core\Contracts\Import\ImportRevertGuards;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Core\Contracts\Import\RevertResult;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Purchasing\Models\Supplier;
use FountainTrade\Purchasing\Services\SupplierDeletion;
use FountainTrade\Purchasing\Services\SupplierInputNormalizer;
use FountainTrade\Purchasing\Services\SupplierRules;
use FountainTrade\Purchasing\Services\SupplierTaxKeyRepair;
use FountainTrade\Purchasing\Services\SupplierWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final readonly class SupplierImportTarget implements ImportTarget
{
    private const array COLUMNS = ['name', 'tax_number', 'email', 'phone', 'country_code', 'postal_code', 'city', 'address_line', 'notes', 'active'];

    private const int CANDIDATE_PAGE = 50;

    public const array MESSAGE_KEYS = [
        'target' => 'purchasing::import.target',
    ];

    public function __construct(
        private SupplierInputNormalizer $normalizer,
        private SupplierRules $rules,
        private SupplierWriter $writer,
        private SupplierTaxKeyRepair $repair,
        private TenantContext $tenants,
        private SupplierDeletion $deletion,
        private ImportRevertGuards $guards,
    ) {}

    public function key(): string
    {
        return 'suppliers';
    }

    public function module(): string
    {
        return 'purchasing';
    }

    public function requiredPermission(): string
    {
        return 'purchasing.manage';
    }

    public function featureFlag(): string
    {
        return 'import.suppliers';
    }

    public function fields(): array
    {
        return [
            new ImportField('name', 'purchasing::import.fields.name', required: true, maxLength: 255, aliases: ['name', 'nev', 'beszallito', 'beszallito neve', 'partner', 'partner neve', 'cegnev', 'supplier', 'supplier name', 'vendor', 'vendor name', 'company', 'company name'], isKey: true),
            new ImportField('tax_number', 'purchasing::import.fields.tax_number', maxLength: 32, aliases: ['tax number', 'tax id', 'vat number', 'vat', 'adoszam', 'eu adoszam', 'kozossegi adoszam'], isKey: true),
            new ImportField('email', 'purchasing::import.fields.email', ImportFieldType::Email, maxLength: 255, aliases: ['email', 'e-mail', 'email cim', 'e-mail cim', 'emailcim']),
            new ImportField('phone', 'purchasing::import.fields.phone', maxLength: 32, aliases: ['phone', 'telefon', 'telefonszam', 'mobil', 'mobile', 'tel']),
            new ImportField('country_code', 'purchasing::import.fields.country_code', ImportFieldType::CountryCode, aliases: ['country', 'country code', 'orszag', 'orszagkod']),
            new ImportField('postal_code', 'purchasing::import.fields.postal_code', maxLength: 16, aliases: ['postal code', 'zip', 'zip code', 'iranyitoszam', 'irsz']),
            new ImportField('city', 'purchasing::import.fields.city', maxLength: 120, aliases: ['city', 'varos', 'telepules']),
            new ImportField('address_line', 'purchasing::import.fields.address_line', maxLength: 255, aliases: ['address', 'address line', 'street', 'cim', 'utca', 'utca hazszam']),
            new ImportField('notes', 'purchasing::import.fields.notes', maxLength: 5000, aliases: ['notes', 'note', 'comment', 'megjegyzes']),
            new ImportField('active', 'purchasing::import.fields.active', ImportFieldType::Boolean, aliases: ['active', 'aktiv', 'allapot', 'status']),
        ];
    }

    public function options(): array
    {
        return [];
    }

    public function naturalKeys(): array
    {
        return [['tax_number'], ['name']];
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

            $outcome = match ($resolution->action) {
                ImportAction::Invalid => ImportOutcome::Failed,
                ImportAction::Skip => ImportOutcome::Skipped,
                ImportAction::Unchanged => ImportOutcome::Unchanged,
                default => null,
            };

            if ($outcome !== null) {
                return new ImportResult($outcome, $resolution->existing?->id, $resolution->issues, $resolution->key);
            }

            $attributes = $this->attributesForWriter($resolution->merged);

            if ($resolution->existing === null) {
                $supplier = $this->writer->create($attributes, $context->actorId, $context->runId);

                return new ImportResult(ImportOutcome::Created, $supplier->id, $resolution->issues, $resolution->key, $this->change(ImportOutcome::Created, $supplier, []));
            }

            $previous = $this->current($resolution->existing);
            $supplier = $this->writer->update($resolution->existing, $attributes, $context->actorId, $context->runId);

            return new ImportResult(ImportOutcome::Updated, $supplier->id, $resolution->issues, $resolution->key, $this->change(ImportOutcome::Updated, $supplier, array_intersect_key($previous, array_flip($resolution->changed))));
        });
    }

    public function revert(ImportChange $change, ImportContext $context): RevertResult
    {
        return DB::transaction(function () use ($change, $context): RevertResult {
            $supplier = Supplier::query()->whereKey((int) $change->entityId)->lockForUpdate()->first();

            if ($supplier === null) {
                return RevertResult::skipped('record_missing');
            }

            if (! $change->matches(ImportChange::fingerprint($this->current($supplier)))) {
                return RevertResult::skipped('modified_since_import');
            }

            if ($change->action === ImportOutcome::Created) {
                if ($this->guards->isReferenced('suppliers', $supplier->id)) {
                    return RevertResult::skipped('record_in_use');
                }

                $this->deletion->delete($supplier, $context->actorId);

                return RevertResult::reverted();
            }

            $restored = array_replace($this->current($supplier), $change->before);

            if ($this->conflicts($supplier, $restored)) {
                return RevertResult::skipped('key_conflict');
            }

            if ($this->validate($restored) !== []) {
                return RevertResult::skipped('previous_value_invalid');
            }

            $this->writer->update($supplier, $this->attributesForWriter($restored), $context->actorId, $context->runId);

            return RevertResult::reverted();
        });
    }

    /**
     * @param  array<string, scalar|null>  $before
     */
    private function change(ImportOutcome $action, Supplier $supplier, array $before): ImportChange
    {
        return new ImportChange($action, $supplier->id, $before, ImportChange::fingerprint($this->current($supplier->refresh())));
    }

    /**
     * @param  array<string, mixed>  $restored
     */
    private function conflicts(Supplier $supplier, array $restored): bool
    {
        $taxKey = SupplierInputNormalizer::taxNumberKey($this->stringOf($restored['tax_number'] ?? null));

        return $taxKey !== null && $taxKey !== '' && Supplier::query()->where('tax_number_key', $taxKey)->whereKeyNot($supplier->id)->exists();
    }

    private function resolve(ImportRecord $record, ImportContext $context, bool $lock): Resolution
    {
        $this->repair->ensure((int) ($this->tenants->currentTenantId() ?? 0));

        $provided = $this->provided($record);
        $taxKey = SupplierInputNormalizer::taxNumberKey($this->stringOf($provided['tax_number'] ?? null));
        $taxKey = $taxKey === '' ? null : $taxKey;
        $nameKey = SupplierInputNormalizer::nameKey($this->stringOf($provided['name'] ?? null));

        if ($taxKey !== null) {
            $matches = $this->lookupByTaxKey($taxKey, $lock);
            $key = 'tax:'.$taxKey;
            $ambiguousField = 'tax_number';
        } elseif ($nameKey !== null) {
            $matches = $this->lookupByName((string) $provided['name'], $nameKey, $lock);
            $key = 'name:'.$nameKey;
            $ambiguousField = 'name';
        } else {
            return Resolution::invalid([new ImportIssue('required_missing', 'name')]);
        }

        if (count($matches) > 1) {
            return Resolution::invalid([new ImportIssue('ambiguous_match', $ambiguousField)], key: $key);
        }

        $existing = $matches[0] ?? null;

        if ($existing !== null && $context->option('on_existing', 'update') === 'skip') {
            return new Resolution(ImportAction::Skip, $existing, $key, [], [], []);
        }

        $merged = $existing === null
            ? $this->forCreate($provided)
            : $this->forUpdate($existing, $provided, $taxKey);

        $issues = $this->validate($merged);

        if ($this->hasErrors($issues)) {
            return Resolution::invalid($issues, $existing, $key);
        }

        if ($existing === null) {
            return new Resolution(ImportAction::Create, null, $key, array_keys($provided), $issues, $merged);
        }

        $changed = $this->changedFields($existing, $merged, array_keys($provided));

        return new Resolution($changed === [] ? ImportAction::Unchanged : ImportAction::Update, $existing, $key, $changed, $issues, $merged);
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

            if ($column === 'active') {
                if (is_bool($record->get('active'))) {
                    $provided['active'] = $record->get('active');
                }

                continue;
            }

            $provided[$column] = $normalized[$column] ?? null;
        }

        return $provided;
    }

    /**
     * @param  array<string, mixed>  $provided
     * @return array<string, mixed>
     */
    private function forCreate(array $provided): array
    {
        $merged = array_replace(array_fill_keys(self::COLUMNS, null), $provided);
        $merged['active'] ??= true;

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $provided
     * @return array<string, mixed>
     */
    private function forUpdate(Supplier $existing, array $provided, ?string $taxKey): array
    {
        if ($taxKey !== null && $existing->tax_number_key === $taxKey) {
            unset($provided['tax_number']);
        }

        if ($taxKey === null) {
            unset($provided['name']);
        }

        return array_replace($this->current($existing), $provided);
    }

    /**
     * @return array<string, scalar|null>
     */
    private function current(Supplier $existing): array
    {
        return [
            'name' => $existing->name,
            'tax_number' => $existing->tax_number,
            'email' => $existing->email,
            'phone' => $existing->phone,
            'country_code' => $existing->country_code,
            'postal_code' => $existing->postal_code,
            'city' => $existing->city,
            'address_line' => $existing->address_line,
            'notes' => $existing->notes,
            'active' => $existing->active,
        ];
    }

    /**
     * @param  array<string, mixed>  $merged
     * @return list<ImportIssue>
     */
    private function validate(array $merged): array
    {
        $validator = Validator::make($merged, $this->rules->rules());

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
            }, (string) $field);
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
    private function changedFields(Supplier $existing, array $merged, array $providedFields): array
    {
        $current = $this->current($existing);
        $changed = [];

        foreach ($providedFields as $field) {
            if (array_key_exists($field, $merged) && $merged[$field] !== $current[$field]) {
                $changed[] = $field;
            }
        }

        return $changed;
    }

    /**
     * @param  array<string, mixed>  $merged
     * @return array{name: string, tax_number?: string|null, email?: string|null, phone?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool}
     */
    private function attributesForWriter(array $merged): array
    {
        /** @var array{name: string, tax_number?: string|null, email?: string|null, phone?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool} $merged */
        return $merged;
    }

    /**
     * @return list<Supplier>
     */
    private function lookupByTaxKey(string $taxKey, bool $lock): array
    {
        $query = Supplier::query()->where('tax_number_key', $taxKey)->orderBy('id')->limit(2);

        if ($lock) {
            $query->lockForUpdate();
        }

        return array_values($query->get()->all());
    }

    /**
     * @return list<Supplier>
     */
    private function lookupByName(string $name, string $nameKey, bool $lock): array
    {
        $matches = [];
        $afterId = 0;

        do {
            /** @var Builder<Supplier> $query */
            $query = Supplier::query()->where('name', $name)->where('id', '>', $afterId)->orderBy('id')->limit(self::CANDIDATE_PAGE);

            if ($lock) {
                $query->lockForUpdate();
            }

            $page = $query->get();

            foreach ($page as $candidate) {
                if (SupplierInputNormalizer::nameKey($candidate->name) === $nameKey) {
                    $matches[] = $candidate;
                }

                $afterId = $candidate->id;
            }
        } while ($page->count() === self::CANDIDATE_PAGE);

        return $matches;
    }

    private function stringOf(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
