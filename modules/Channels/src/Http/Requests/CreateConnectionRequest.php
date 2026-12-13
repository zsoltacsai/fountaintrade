<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class CreateConnectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'connector' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:120'],
            'base_url' => ['required', 'string', 'max:500'],
        ];
    }
}
