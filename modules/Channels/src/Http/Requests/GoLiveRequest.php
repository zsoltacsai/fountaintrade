<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Requests;

use FountainTrade\Channels\Services\OutboundControl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GoLiveRequest extends FormRequest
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
            'reason' => ['required', 'string', Rule::in(OutboundControl::LIVE_REASONS)],
        ];
    }
}
