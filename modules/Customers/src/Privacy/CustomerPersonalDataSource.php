<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Privacy;

use FountainTrade\Core\Contracts\Privacy\PersonalDataExport;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSource;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubject;
use FountainTrade\Customers\Models\Customer;

final readonly class CustomerPersonalDataSource implements PersonalDataSource
{
    public const string SUBJECT_TYPE = 'customer';

    public function supports(string $subjectType): bool
    {
        return $subjectType === self::SUBJECT_TYPE;
    }

    public function exists(PersonalDataSubject $subject): bool
    {
        return Customer::query()->whereKey($subject->id)->exists();
    }

    public function collect(PersonalDataSubject $subject): PersonalDataExport
    {
        $customer = Customer::query()->whereKey($subject->id)->first();

        if ($customer === null) {
            return new PersonalDataExport('customers', []);
        }

        return new PersonalDataExport('customers', [[
            'id' => $customer->id,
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
            'created_at' => $customer->created_at?->toIso8601String(),
            'updated_at' => $customer->updated_at?->toIso8601String(),
        ]]);
    }
}
