<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Http\Requests;

use FountainTrade\Inventory\Contracts\StockMovementReason;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RecordStockMovementRequest extends FormRequest
{
    use NormalizesInventoryInput;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'product_sku' => ['required', 'string', 'max:64'],
            'reason' => ['required', Rule::in(array_map(static fn (StockMovementReason $reason): string => $reason->value, StockMovementReason::manual()))],
            'quantity' => ['required', 'string', 'regex:/^-?\d{1,9}(?:\.\d{1,3})?$/'],
            'note' => ['nullable', 'string', 'max:500'],
            'lot_number' => ['nullable', 'string', 'max:64'],
            'expires_on' => ['nullable', 'date_format:Y-m-d'],
            'operation_key' => ['nullable', 'string', 'max:64'],
        ];
    }
}
