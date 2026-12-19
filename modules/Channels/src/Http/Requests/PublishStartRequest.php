<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PublishStartRequest extends FormRequest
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
            'after' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
