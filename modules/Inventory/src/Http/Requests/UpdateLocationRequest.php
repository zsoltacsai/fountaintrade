<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateLocationRequest extends FormRequest
{
    use NormalizesInventoryInput;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'code' => [
                'required',
                'string',
                'max:32',
                Rule::unique('inventory_locations', 'code')
                    ->where('tenant_id', $this->currentTenantId())
                    ->ignore($this->route('location')),
            ],
            'name' => ['required', 'string', 'max:120'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:32'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
