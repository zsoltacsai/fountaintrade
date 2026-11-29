<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateTenantPlanRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'plan' => ['required', 'string', Rule::exists('core_plans', 'slug')],
            'addons' => ['sometimes', 'array'],
            'addons.*' => ['string', Rule::exists('core_addons', 'slug')],
        ];
    }

    /**
     * @return list<string>
     */
    public function addons(): array
    {
        $addons = $this->input('addons');
        $addons = is_array($addons) ? $addons : [];

        return array_values(array_map(static fn (mixed $addon): string => (string) $addon, $addons));
    }
}
