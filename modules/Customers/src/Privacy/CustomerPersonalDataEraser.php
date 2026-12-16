<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Privacy;

use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\PersonalDataEraser;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubject;
use FountainTrade\Customers\Models\Customer;

final readonly class CustomerPersonalDataEraser implements PersonalDataEraser
{
    public const int PRIORITY = 100;

    public function supports(string $subjectType): bool
    {
        return $subjectType === CustomerPersonalDataSource::SUBJECT_TYPE;
    }

    public function priority(): int
    {
        return self::PRIORITY;
    }

    public function erase(PersonalDataSubject $subject): ErasureOutcome
    {
        $customer = Customer::query()->whereKey($subject->id)->lockForUpdate()->first();

        if ($customer === null) {
            return new ErasureOutcome('customers');
        }

        $customer->forceFill([
            'name' => '[anonymized #'.$customer->id.']',
            'email' => null,
            'phone' => null,
            'tax_number' => null,
            'tax_number_key' => null,
            'tax_number_claim' => null,
            'country_code' => null,
            'postal_code' => null,
            'city' => null,
            'address_line' => null,
            'notes' => null,
            'active' => false,
            'anonymized_at' => $customer->anonymized_at ?? now(),
        ])->save();

        return new ErasureOutcome('customers', anonymized: 1);
    }
}
