<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PairConnectionRequest extends FormRequest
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
            'credentials' => ['required', 'array', 'max:4'],
            'credentials.*' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return list<string>
     */
    public function dontFlash(): array
    {
        return ['credentials'];
    }
}
