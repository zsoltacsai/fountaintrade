<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Services;

use Closure;
use FountainTrade\Core\Contracts\Countries\CountryRepository;
use FountainTrade\Customers\Contracts\CustomerType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

final readonly class CustomerRules
{
    public function __construct(private CountryRepository $countries) {}

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $countries = $this->countries;

        return [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(CustomerType::class)],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'tax_number' => ['nullable', 'string', 'max:32', new CustomerTaxNumberRule($countries)],
            'country_code' => [
                'nullable',
                'string',
                'size:2',
                'alpha:ascii',
                static function (string $attribute, mixed $value, Closure $fail) use ($countries): void {
                    if (is_string($value) && $countries->find($value) === null) {
                        $fail(__('customers::customers.validation.unknown_country'));
                    }
                },
            ],
            'postal_code' => ['nullable', 'string', 'max:16'],
            'city' => ['nullable', 'string', 'max:120'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
