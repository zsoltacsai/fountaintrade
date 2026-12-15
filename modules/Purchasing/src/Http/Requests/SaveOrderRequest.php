<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class SaveOrderRequest extends FormRequest
{
    use NormalizesPurchaseLines;

    protected function prepareForValidation(): void
    {
        $expectedOn = $this->input('expected_on');

        $this->merge([
            'lines' => $this->normalizedLines(),
            'note' => $this->normalizedNote(),
            'expected_on' => is_string($expectedOn) && trim($expectedOn) !== '' ? trim($expectedOn) : null,
        ]);
    }

    public function authorize(): bool
    {
        return Gate::allows('purchasing.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', 'min:1'],
            'location_id' => ['required', 'integer', 'min:1'],
            'expected_on' => ['nullable', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:500'],
            ...$this->lineRules(),
        ];
    }
}
