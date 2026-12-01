<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreDailyClosingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $locationId = $this->input('location_id');

        $this->merge([
            'date' => is_string($this->input('date')) && trim((string) $this->input('date')) !== ''
                ? trim((string) $this->input('date'))
                : now()->toDateString(),
            'location_id' => $locationId === '' || $locationId === null ? null : $locationId,
            'note' => is_string($this->input('note')) && trim((string) $this->input('note')) !== ''
                ? trim((string) $this->input('note'))
                : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'location_id' => ['nullable', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
