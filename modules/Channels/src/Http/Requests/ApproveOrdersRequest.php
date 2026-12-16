<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Requests;

use FountainTrade\Channels\Services\OrderApprovals;
use Illuminate\Foundation\Http\FormRequest;

final class ApproveOrdersRequest extends FormRequest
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
            'operation_key' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,64}$/'],
            'order_ids' => ['required', 'array', 'min:1', 'max:'.OrderApprovals::MAX_BATCH],
            'order_ids.*' => ['integer', 'min:1'],
        ];
    }
}
