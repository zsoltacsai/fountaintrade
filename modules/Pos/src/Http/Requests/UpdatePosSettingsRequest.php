<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class UpdatePosSettingsRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sale_sound_enabled' => ['sometimes', 'boolean'],
            'manual_line_requires_approval' => ['sometimes', 'boolean'],
            'use_receipt_name' => ['sometimes', 'boolean'],
        ];
    }
}
