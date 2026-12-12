<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http\Requests;

use FountainTrade\Manufacturing\Contracts\BomFulfilment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveBomRequest extends FormRequest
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
            'product_sku' => [$this->isMethod('POST') ? 'required' : 'nullable', 'string', 'max:64'],
            'output_quantity' => ['required', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
            'labor_minutes' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'labor_cost_fixed' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'overhead_cost_fixed' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'fulfilment' => ['required', 'string', Rule::enum(BomFulfilment::class)],
            'valid_from' => ['nullable', 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.component_sku' => ['required', 'string', 'max:64'],
            'lines.*.quantity' => ['required', 'string', 'max:20'],
            'lines.*.loss_percent' => ['nullable', 'string', 'max:6'],
            'lines.*.note' => ['nullable', 'string', 'max:500'],
            'lines.*.substitutes' => ['nullable', 'array', 'max:10'],
            'lines.*.substitutes.*.sku' => ['required', 'string', 'max:64'],
            'lines.*.substitutes.*.ratio' => ['required', 'string', 'max:12'],
            'outputs' => ['nullable', 'array', 'max:20'],
            'outputs.*.sku' => ['required', 'string', 'max:64'],
            'outputs.*.quantity' => ['required', 'string', 'max:20'],
            'outputs.*.cost_share_percent' => ['nullable', 'string', 'max:6'],
        ];
    }
}
