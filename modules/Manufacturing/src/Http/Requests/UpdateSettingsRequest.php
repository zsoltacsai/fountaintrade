<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http\Requests;

use FountainTrade\Manufacturing\Settings\ManufacturingMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateSettingsRequest extends FormRequest
{
    public const int MAX_OVER_COMPLETION_BASIS_POINTS = 5000;

    public const int MAX_HOURLY_RATE = 100_000_000;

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
            'mode' => ['required', 'string', Rule::enum(ManufacturingMode::class)],
            'default_location_id' => ['nullable', 'integer', 'min:1'],
            'over_completion_basis_points' => ['required', 'integer', 'min:0', 'max:'.self::MAX_OVER_COMPLETION_BASIS_POINTS],
            'labor_rate_per_hour' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_HOURLY_RATE],
            'overhead_rate_per_hour' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_HOURLY_RATE],
            'allow_negative_stock' => ['nullable', 'boolean'],
        ];
    }
}
