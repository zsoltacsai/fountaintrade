<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Services;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;

final class CustomerTaxNumberRule implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(private readonly CustomerTaxNumberValidator $validator) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $failure = $this->validator->failure($value, $this->data['type'] ?? null, $this->data['country_code'] ?? null);

        if ($failure !== null) {
            $fail(__('customers::customers.validation.'.$failure));
        }
    }
}
