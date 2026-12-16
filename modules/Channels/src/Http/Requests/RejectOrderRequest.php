<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Requests;

use FountainTrade\Channels\Services\OrderApprovals;
use Illuminate\Foundation\Http\FormRequest;

final class RejectOrderRequest extends FormRequest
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
            'reason' => ['required', 'string', 'max:'.OrderApprovals::MAX_REASON],
        ];
    }
}
