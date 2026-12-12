<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ReverseCompletionRequest extends FormRequest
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
            'operation_key' => ['required', 'string', 'max:64'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
