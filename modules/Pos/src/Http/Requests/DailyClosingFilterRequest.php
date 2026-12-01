<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class DailyClosingFilterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $locationId = $this->input('location_id');

        $this->merge([
            'date' => is_string($this->input('date')) && trim((string) $this->input('date')) !== ''
                ? trim((string) $this->input('date'))
                : null,
            'from' => is_string($this->input('from')) && trim((string) $this->input('from')) !== ''
                ? trim((string) $this->input('from'))
                : null,
            'to' => is_string($this->input('to')) && trim((string) $this->input('to')) !== ''
                ? trim((string) $this->input('to'))
                : null,
            'location_id' => $locationId === '' || $locationId === null ? null : $locationId,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'location_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
