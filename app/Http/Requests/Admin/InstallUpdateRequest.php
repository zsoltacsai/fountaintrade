<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class InstallUpdateRequest extends FormRequest
{
    use RecordsRejectedUpdateRequest;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'string', 'max:64', 'regex:/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/'],
            'password' => ['required', 'string', 'current_password'],
        ];
    }

    protected function updateAction(): string
    {
        return 'deploy';
    }
}
