<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Http\Requests;

use FountainTrade\Customers\Models\Customer;
use FountainTrade\Customers\Services\CustomerRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateCustomerRequest extends FormRequest
{
    use NormalizesCustomerInput;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $customer = $this->route('customer');

        return [
            ...app(CustomerRules::class)->rules($customer instanceof Customer ? $customer : null, $this->input('tax_number')),
            'updated_at' => ['nullable', 'date'],
        ];
    }
}
