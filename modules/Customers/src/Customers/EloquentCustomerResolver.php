<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Customers;

use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccess;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessKind;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessLog;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Customers\Contracts\CustomerResolution;
use FountainTrade\Customers\Contracts\CustomerResolver;
use FountainTrade\Customers\Contracts\ExternalCustomer;
use FountainTrade\Customers\Contracts\ExternalCustomerRejected;
use FountainTrade\Customers\Exceptions\TaxNumberAlreadyUsed;
use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Services\CustomerInputNormalizer;
use FountainTrade\Customers\Services\CustomerWriter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class EloquentCustomerResolver implements CustomerResolver
{
    private const int MAX_NAME = 190;

    private const int MAX_SOURCE = 24;

    private const int MAX_REFERENCE = 64;

    private const int LOCK_SECONDS = 10;

    public function __construct(
        private CustomerWriter $writer,
        private Entitlements $entitlements,
        private PersonalDataAccessLog $accessLog,
        private TenantContext $tenantContext,
    ) {}

    public function findOrCreate(ExternalCustomer $customer): CustomerResolution
    {
        if ($this->tenantContext->currentTenantId() === null || $this->tenantContext->currentTenantId() === '') {
            throw MissingTenantContext::forModel(Customer::class);
        }

        if (! $this->entitlements->hasModule('customers')) {
            throw ExternalCustomerRejected::because('module_not_entitled');
        }

        $name = trim($customer->name);
        $email = $customer->email === null ? null : mb_strtolower(trim($customer->email));
        $email = $email === '' ? null : $email;

        if ($name === '' || mb_strlen($name) > self::MAX_NAME) {
            throw ExternalCustomerRejected::because('invalid_name');
        }

        if ($customer->source === '' || mb_strlen($customer->source) > self::MAX_SOURCE
            || ($customer->sourceReference !== null && mb_strlen($customer->sourceReference) > self::MAX_REFERENCE)) {
            throw ExternalCustomerRejected::because('invalid_source');
        }

        if ($email !== null && (mb_strlen($email) > self::MAX_NAME || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            throw ExternalCustomerRejected::because('invalid_email');
        }

        return $this->serialized((string) $this->tenantContext->currentTenantId(), $email, fn (): CustomerResolution => $this->resolve($customer, $name, $email));
    }

    /**
     * @param  callable(): CustomerResolution  $resolve
     */
    private function serialized(string $tenantId, ?string $email, callable $resolve): CustomerResolution
    {
        if ($email === null) {
            return $resolve();
        }

        $name = 'ft-customer-resolve:'.$tenantId.':'.sha1($email);

        if ((int) (DB::selectOne('SELECT GET_LOCK(?, ?) AS acquired', [$name, self::LOCK_SECONDS])->acquired ?? 0) !== 1) {
            throw ExternalCustomerRejected::because('resolver_busy');
        }

        try {
            return $resolve();
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$name]);
        }
    }

    private function resolve(ExternalCustomer $customer, string $name, ?string $email): CustomerResolution
    {
        $existing = $this->existing($customer->taxNumber, $email);

        if ($existing !== null) {
            return $this->found($existing);
        }

        try {
            $created = DB::transaction(function () use ($customer, $name, $email): Customer {
                $new = $this->writer->create([
                    'name' => $name,
                    'type' => $customer->type,
                    'email' => $email,
                    'phone' => $customer->phone,
                    'tax_number' => $customer->taxNumber === null || trim($customer->taxNumber) === '' ? null : trim($customer->taxNumber),
                    'country_code' => $customer->countryCode,
                    'postal_code' => $customer->postalCode,
                    'city' => $customer->city,
                    'address_line' => $customer->addressLine,
                ], Auth::id() === null ? null : (int) Auth::id());

                $new->forceFill(['source' => $customer->source, 'source_reference' => $customer->sourceReference])->save();

                return $new;
            });
        } catch (TaxNumberAlreadyUsed) {
            $raced = $this->existing($customer->taxNumber, null);

            if ($raced === null) {
                throw ExternalCustomerRejected::because('tax_number_conflict');
            }

            return $this->found($raced);
        } catch (ValidationException $exception) {
            throw ExternalCustomerRejected::because(array_key_exists('tax_number', $exception->errors()) ? 'invalid_tax_number' : 'invalid_customer');
        }

        return new CustomerResolution($created->toData(), true);
    }

    private function existing(?string $taxNumber, ?string $email): ?Customer
    {
        $taxKey = CustomerInputNormalizer::taxNumberKey($taxNumber);

        if ($taxKey !== null && $taxKey !== '') {
            $byTax = Customer::query()->whereNull('anonymized_at')->where('tax_number_key', $taxKey)->first();

            if ($byTax !== null) {
                return $byTax;
            }
        }

        if ($email === null) {
            return null;
        }

        $matches = Customer::query()->whereNull('anonymized_at')->whereRaw('LOWER(email) = ?', [$email])->orderBy('id')->limit(2)->get();

        if ($matches->count() > 1) {
            throw ExternalCustomerRejected::because('ambiguous_customer');
        }

        return $matches->first();
    }

    private function found(Customer $customer): CustomerResolution
    {
        $this->accessLog->record(new PersonalDataAccess(
            kind: PersonalDataAccessKind::Viewed,
            subjectType: 'customers_customer',
            subjectId: $customer->id,
            count: 1,
            purpose: 'customer_resolve',
            fields: ['identity', 'contact', 'address', 'tax_id'],
        ));

        return new CustomerResolution($customer->toData(), false);
    }
}
