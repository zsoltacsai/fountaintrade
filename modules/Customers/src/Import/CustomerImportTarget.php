<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Import;

use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportChange;
use FountainTrade\Core\Contracts\Import\ImportContext;
use FountainTrade\Core\Contracts\Import\ImportField;
use FountainTrade\Core\Contracts\Import\ImportFieldType;
use FountainTrade\Core\Contracts\Import\ImportIssue;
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
use FountainTrade\Customers\Contracts\CustomerType;
use FountainTrade\Customers\Exceptions\TaxNumberAlreadyUsed;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Services\CustomerDeletion;
use FountainTrade\Customers\Services\CustomerInputNormalizer;
use FountainTrade\Customers\Services\CustomerRules;
use FountainTrade\Customers\Services\CustomerTaxKeyRepair;
use FountainTrade\Customers\Services\CustomerWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class CustomerImportTarget implements ImportTarget
{
    private const array COLUMNS = ['name', 'type', 'email', 'phone', 'tax_number', 'country_code', 'postal_code', 'city', 'address_line', 'notes', 'active'];

    private const int FALLBACK_PAGE = 50;

    public const array MESSAGE_KEYS = [
        'target' => 'customers::import.target',
        'type_required' => 'customers::import.issues.type_required',
        'fallback_key_used' => 'customers::import.issues.fallback_key_used',
    ];

    public function __construct(
        private CustomerInputNormalizer $normalizer,
        private CustomerRules $rules,
        private CustomerWriter $writer,
        private CustomerTaxKeyRepair $repair,
        private TenantContext $tenants,
        private CustomerDeletion $deletion,
        private ImportRevertGuards $guards,
    ) {}

    public function key(): string
    {
        return 'customers';
    }

    public function module(): string
    {
        return 'customers';
    }

    public function requiredPermission(): string
    {
        return 'customers.manage';
    }

    public function featureFlag(): string
    {
        return 'import.customers';
    }

    public function fields(): array
    {
        return [
            new ImportField('name', 'customers::import.fields.name', required: true, maxLength: 255, aliases: ['name', 'nev', 'vevo neve', 'ugyfel neve', 'partner neve', 'cegnev', 'customer name', 'company', 'company name']),
            new ImportField('type', 'customers::import.fields.type', ImportFieldType::Enum, enumValues: array_map(static fn (CustomerType $type): string => $type->value, CustomerType::cases()), enumAliases: $this->typeAliases(), aliases: ['type', 'tipus', 'vevotipus', 'ugyfeltipus', 'customer type']),
            new ImportField('email', 'customers::import.fields.email', ImportFieldType::Email, maxLength: 255, aliases: ['email', 'e-mail', 'email cim', 'e-mail cim', 'emailcim'], isKey: true),
            new ImportField('phone', 'customers::import.fields.phone', maxLength: 32, aliases: ['phone', 'telefon', 'telefonszam', 'mobil', 'mobile', 'tel']),
            new ImportField('tax_number', 'customers::import.fields.tax_number', maxLength: 32, aliases: ['tax number', 'tax id', 'vat number', 'vat', 'adoszam', 'eu adoszam', 'kozossegi adoszam'], isKey: true),
            new ImportField('country_code', 'customers::import.fields.country_code', ImportFieldType::CountryCode, aliases: ['country', 'country code', 'orszag', 'orszagkod']),
            new ImportField('postal_code', 'customers::import.fields.postal_code', maxLength: 16, aliases: ['postal code', 'zip', 'zip code', 'iranyitoszam', 'irsz']),
            new ImportField('city', 'customers::import.fields.city', maxLength: 120, aliases: ['city', 'varos', 'telepules']),
            new ImportField('address_line', 'customers::import.fields.address_line', maxLength: 255, aliases: ['address', 'address line', 'street', 'cim', 'utca', 'utca hazszam']),
            new ImportField('notes', 'customers::import.fields.notes', maxLength: 5000, aliases: ['notes', 'note', 'comment', 'megjegyzes']),
            new ImportField('active', 'customers::import.fields.active', ImportFieldType::Boolean, aliases: ['active', 'aktiv', 'allapot', 'status']),
        ];
    }

    public function options(): array
    {
        $typeLabels = ['auto' => 'customers::import.options.values.auto'];

        foreach (CustomerType::cases() as $type) {
            $typeLabels[$type->value] = 'customers::customers.types.'.$type->value;
        }

        return [
            new ImportOption('default_type', 'customers::import.options.default_type', array_keys($typeLabels), 'auto', 'customers::import.options.default_type_help', $typeLabels),
            new ImportOption('fallback_key', 'customers::import.options.fallback_key', ['off', 'on'], 'off', 'customers::import.options.fallback_key_help', ['off' => 'customers::import.options.values.off', 'on' => 'customers::import.options.values.on']),
        ];
    }

    public function naturalKeys(): array
    {
        return [['tax_number'], ['email']];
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

            try {
                if ($resolution->existing === null) {
                    $customer = $this->writer->create($attributes, $context->actorId, $context->runId);

                    return new ImportResult(ImportOutcome::Created, $customer->id, $resolution->issues, $resolution->key, $this->change(ImportOutcome::Created, $customer, []));
                }

                $previous = $this->state($resolution->existing);
                $customer = $this->writer->update($resolution->existing, $attributes, $context->actorId, $context->runId);

                return new ImportResult(ImportOutcome::Updated, $customer->id, $resolution->issues, $resolution->key, $this->change(ImportOutcome::Updated, $customer, array_intersect_key($previous, array_flip($resolution->changed))));
            } catch (TaxNumberAlreadyUsed) {
                return new ImportResult(ImportOutcome::Failed, $resolution->existing?->id, [new ImportIssue('key_conflict', 'tax_number')], $resolution->key);
            } catch (ValidationException) {
                return new ImportResult(ImportOutcome::Failed, $resolution->existing?->id, [new ImportIssue('invalid_value', 'tax_number')], $resolution->key);
            }
        });
    }

    public function revert(ImportChange $change, ImportContext $context): RevertResult
    {
        return DB::transaction(function () use ($change, $context): RevertResult {
            $customer = Customer::query()->whereKey((int) $change->entityId)->lockForUpdate()->first();

            if ($customer === null) {
                return RevertResult::skipped('record_missing');
            }

            if (! $change->matches(ImportChange::fingerprint($this->state($customer)))) {
                return RevertResult::skipped('modified_since_import');
            }

            if ($change->action === ImportOutcome::Created) {
                if ($this->guards->isReferenced('customers', $customer->id)) {
                    return RevertResult::skipped('record_in_use');
                }

                $this->deletion->delete($customer, $context->actorId);

                return RevertResult::reverted();
            }

            $restored = array_replace($this->state($customer), $change->before);

            if ($this->conflicts($customer, $restored)) {
                return RevertResult::skipped('key_conflict');
            }

            if ($this->validate($restored) !== []) {
                return RevertResult::skipped('previous_value_invalid');
            }

            try {
                $this->writer->update($customer, $this->attributesForWriter($restored), $context->actorId, $context->runId);
            } catch (TaxNumberAlreadyUsed) {
                return RevertResult::skipped('key_conflict');
            } catch (ValidationException) {
                return RevertResult::skipped('previous_value_invalid');
            }

            return RevertResult::reverted();
        });
    }

    /**
     * @param  array<string, scalar|null>  $before
     */
    private function change(ImportOutcome $action, Customer $customer, array $before): ImportChange
    {
        return new ImportChange($action, $customer->id, $before, ImportChange::fingerprint($this->state($customer->refresh())));
    }

    /**
     * @param  array<string, mixed>  $restored
     */
    private function conflicts(Customer $customer, array $restored): bool
    {
        $taxKey = CustomerInputNormalizer::taxNumberKey($this->stringOf($restored['tax_number'] ?? null));

        if ($taxKey !== null && $taxKey !== '' && $this->exactKey(Customer::query(), 'tax_number_key', $taxKey)->whereKeyNot($customer->id)->exists()) {
            return true;
        }

        $emailKey = CustomerInputNormalizer::emailKey($this->stringOf($restored['email'] ?? null));

        return $emailKey !== null && $this->exactKey(Customer::query(), 'email', $emailKey)->whereKeyNot($customer->id)->exists();
    }

    /**
     * @return array<string, scalar|null>
     */
    private function state(Customer $customer): array
    {
        return [
            'name' => $customer->name,
            'type' => $customer->type->value,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'tax_number' => $customer->tax_number,
            'country_code' => $customer->country_code,
            'postal_code' => $customer->postal_code,
            'city' => $customer->city,
            'address_line' => $customer->address_line,
            'notes' => $customer->notes,
            'active' => $customer->active,
        ];
    }

    private function resolve(ImportRecord $record, ImportContext $context, bool $lock): Resolution
    {
        $tenantId = (int) ($this->tenants->currentTenantId() ?? 0);
        $this->repair->ensure($tenantId);

        $provided = $this->provided($record);
        $taxKey = CustomerInputNormalizer::taxNumberKey($this->stringOf($provided['tax_number'] ?? null));
        $taxKey = $taxKey === '' ? null : $taxKey;
        $emailKey = CustomerInputNormalizer::emailKey($this->stringOf($provided['email'] ?? null));
        $fallback = $taxKey === null && $emailKey === null && $context->option('fallback_key', 'off') === 'on';

        $issues = [];

        $adopted = false;

        if ($taxKey !== null) {
            $matches = $this->lookup(fn ($query) => $this->exactKey($query, 'tax_number_key', $taxKey), $lock);
            $key = 'tax:'.$taxKey;
            $ambiguousField = 'tax_number';

            if ($matches === [] && $emailKey !== null) {
                $matches = $this->lookup(fn ($query) => $this->exactKey($query, 'email', $emailKey)->where(static function ($untaxed): void {
                    $untaxed->whereNull('tax_number_key')->orWhere('tax_number_key', '');
                }), $lock);
                $adopted = $matches !== [];
                $ambiguousField = 'email';
            }
        } elseif ($emailKey !== null) {
            $matches = $this->lookup(fn ($query) => $this->exactKey($query, 'email', $emailKey), $lock);
            $key = 'email:'.$emailKey;
            $ambiguousField = 'email';
        } elseif ($fallback) {
            $fallbackKey = $this->fallbackKey($provided);

            if ($fallbackKey === null) {
                return Resolution::invalid([new ImportIssue('missing_key')]);
            }

            $matches = $this->fallbackMatches($provided, $lock);
            $key = 'addr:'.$fallbackKey;
            $ambiguousField = 'name';
            $issues[] = new ImportIssue('fallback_key_used', null, ImportSeverity::Warning);
        } else {
            return Resolution::invalid([new ImportIssue('missing_key')]);
        }

        if (count($matches) > 1) {
            return Resolution::invalid([new ImportIssue('ambiguous_match', $ambiguousField)], key: $key);
        }

        $existing = $matches[0] ?? null;

        if ($existing !== null && ! $adopted && $taxKey !== null && $emailKey !== null) {
            $sameEmail = $this->lookup(fn ($query) => $this->exactKey($query, 'email', $emailKey), false);

            if (count($sameEmail) === 1 && $sameEmail[0]->id !== $existing->id) {
                return Resolution::invalid([new ImportIssue('key_conflict', 'email')], $existing, $key);
            }
        }

        if ($existing !== null && $context->option('on_existing', 'update') === 'skip') {
            return new Resolution(ImportAction::Skip, $existing, $key, [], [...$issues], []);
        }

        $merged = $existing === null
            ? $this->forCreate($provided, $context, $issues)
            : $this->forUpdate($existing, $provided, $taxKey);

        $issues = [...$issues, ...$this->validate($merged, $existing)];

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

            $provided[$column] = match ($column) {
                'type' => is_string($record->get('type')) ? mb_strtolower(trim((string) $record->get('type'))) : null,
                'active' => is_bool($record->get('active')) ? $record->get('active') : null,
                default => $normalized[$column] ?? null,
            };
        }

        return $provided;
    }

    /**
     * @param  array<string, mixed>  $provided
     * @param  list<ImportIssue>  $issues
     * @return array<string, mixed>
     */
    private function forCreate(array $provided, ImportContext $context, array &$issues): array
    {
        $merged = array_replace(array_fill_keys(self::COLUMNS, null), $provided);
        $merged['active'] ??= true;

        if (($merged['type'] ?? null) === null) {
            $option = $context->option('default_type', 'auto');

            if ($option !== 'auto') {
                $merged['type'] = $option;
            } else {
                $type = $this->inferredType($merged);

                if ($type === null) {
                    $issues[] = new ImportIssue('type_required', 'type');
                } else {
                    $merged['type'] = $type;
                }
            }
        }

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $provided
     * @return array<string, mixed>
     */
    private function forUpdate(Customer $existing, array $provided, ?string $taxKey): array
    {
        if ($taxKey !== null && $existing->tax_number_key === $taxKey) {
            unset($provided['tax_number']);
        }

        return array_replace($this->state($existing), $provided);
    }

    /**
     * @param  array<string, mixed>  $merged
     */
    private function inferredType(array $merged): ?string
    {
        $tax = CustomerInputNormalizer::taxNumberKey($this->stringOf($merged['tax_number'] ?? null));

        if ($tax === null || $tax === '') {
            return CustomerType::PrivatePerson->value;
        }

        $country = $merged['country_code'] ?? null;

        return $country === null || $country === 'HU' ? CustomerType::DomesticCompany->value : null;
    }

    /**
     * @param  array<string, mixed>  $merged
     * @return list<ImportIssue>
     */
    private function validate(array $merged, ?Customer $existing = null): array
    {
        $rules = $this->rules->rules();

        if ($existing !== null && $this->taxNumberUnchanged($existing, $merged)) {
            $rules['tax_number'] = ['nullable', 'string', 'max:32'];
        }

        $validator = Validator::make($merged, $rules);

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
     * @param  array<string, mixed>  $merged
     */
    private function taxNumberUnchanged(Customer $existing, array $merged): bool
    {
        $mergedKey = CustomerInputNormalizer::taxNumberKey($this->stringOf($merged['tax_number'] ?? null));

        return $mergedKey === $existing->tax_number_key;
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
    private function changedFields(Customer $existing, array $merged, array $providedFields): array
    {
        $current = $this->state($existing);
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
     * @return array{name: string, type: CustomerType, email?: string|null, phone?: string|null, tax_number?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool}
     */
    private function attributesForWriter(array $merged): array
    {
        /** @var array{name: string, type: string, email?: string|null, phone?: string|null, tax_number?: string|null, country_code?: string|null, postal_code?: string|null, city?: string|null, address_line?: string|null, notes?: string|null, active?: bool} $merged */
        return [...$merged, 'type' => CustomerType::from($merged['type'])];
    }

    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    private function exactKey(Builder $query, string $column, string $key): Builder
    {
        $query->where($column, $key);

        if ($query->getModel()->getConnection()->getDriverName() !== 'sqlite') {
            $query->whereRaw($column === 'email' ? 'BINARY `email` = ?' : 'BINARY `tax_number_key` = ?', [$key]);
        }

        return $query;
    }

    /**
     * @param  callable(Builder<Customer>): mixed  $where
     * @return list<Customer>
     */
    private function lookup(callable $where, bool $lock): array
    {
        $query = Customer::query();
        $where($query);
        $query->orderBy('id')->limit(2);

        if ($lock) {
            $query->lockForUpdate();
        }

        return array_values($query->get()->all());
    }

    /**
     * @param  array<string, mixed>  $provided
     */
    private function fallbackKey(array $provided): ?string
    {
        $name = $this->squash($this->stringOf($provided['name'] ?? null));

        if ($name === '') {
            return null;
        }

        $parts = [$name];

        foreach (['postal_code', 'city', 'address_line'] as $field) {
            $parts[] = $this->squash($this->stringOf($provided[$field] ?? null));
        }

        return implode('|', $parts);
    }

    /**
     * @param  array<string, mixed>  $provided
     * @return list<Customer>
     */
    private function fallbackMatches(array $provided, bool $lock): array
    {
        $key = $this->fallbackKey($provided);
        $name = $this->stringOf($provided['name'] ?? null);

        if ($key === null || $name === null) {
            return [];
        }

        $matches = [];
        $afterId = 0;

        do {
            $query = Customer::query()->where('name', $name)->where('id', '>', $afterId)->orderBy('id')->limit(self::FALLBACK_PAGE);

            if ($lock) {
                $query->lockForUpdate();
            }

            $page = $query->get();

            foreach ($page as $candidate) {
                $candidateKey = implode('|', [
                    $this->squash($candidate->name),
                    $this->squash($candidate->postal_code),
                    $this->squash($candidate->city),
                    $this->squash($candidate->address_line),
                ]);

                if ($candidateKey === $key) {
                    $matches[] = $candidate;
                }

                $afterId = $candidate->id;
            }
        } while ($page->count() === self::FALLBACK_PAGE);

        return $matches;
    }

    private function squash(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $value)));
    }

    private function stringOf(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * @return array<string, string>
     */
    private function typeAliases(): array
    {
        $aliases = [];

        foreach (CustomerType::cases() as $type) {
            foreach (['hu', 'en'] as $locale) {
                $aliases[$this->aliasKey(__('customers::customers.types.'.$type->value, [], $locale))] = $type->value;
            }
        }

        return $aliases;
    }

    private function aliasKey(string $label): string
    {
        return mb_strtolower(trim($label));
    }
}
