<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateTenantModulesRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'modules' => ['required', 'array'],
            'modules.*' => ['boolean'],
        ];
    }

    /**
     * @return array<string, bool>
     */
    public function modules(): array
    {
        $modules = $this->input('modules');
        $modules = is_array($modules) ? $modules : [];

        $normalized = [];

        foreach ($modules as $module => $enabled) {
            if (is_string($module) && $module !== '') {
                $normalized[$module] = (bool) $enabled;
            }
        }

        return $normalized;
    }
}
