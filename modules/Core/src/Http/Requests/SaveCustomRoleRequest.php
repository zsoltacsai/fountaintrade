<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Requests;

use FountainTrade\Core\Authorization\CustomRoleService;
use FountainTrade\Core\Authorization\PermissionCatalog;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveCustomRoleRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.CustomRoleService::NAME_MAX_LENGTH],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(app(PermissionCatalog::class)->names())],
        ];
    }
}
