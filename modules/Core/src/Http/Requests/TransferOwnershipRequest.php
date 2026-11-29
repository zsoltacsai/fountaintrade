<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Requests;

use FountainTrade\Core\Authorization\CustomRoleService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class TransferOwnershipRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'actor_role' => ['nullable', 'string', 'max:'.CustomRoleService::NAME_MAX_LENGTH],
        ];
    }
}
