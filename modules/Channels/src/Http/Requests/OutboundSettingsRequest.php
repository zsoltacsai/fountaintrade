<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Requests;

use FountainTrade\Channels\Services\OutboundSettingsData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class OutboundSettingsRequest extends FormRequest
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
            'location_ids' => ['present', 'array', 'max:'.OutboundSettingsData::MAX_LOCATIONS],
            'location_ids.*' => ['integer', 'min:1'],
            'reserve_mode' => ['required', 'string', Rule::in([OutboundSettingsData::FIXED, OutboundSettingsData::PERCENT])],
            'reserve' => ['required', 'string', 'max:12'],
            'delay' => ['required', 'integer', 'min:0', 'max:'.OutboundSettingsData::MAX_DELAY],
            'price_sync' => ['required', 'boolean'],
            'price_source' => ['required', 'string', Rule::in([OutboundSettingsData::SOURCE_VENDOLUM, OutboundSettingsData::SOURCE_STORE])],
            'rate_limit' => ['required', 'integer', 'min:'.OutboundSettingsData::MIN_RATE_LIMIT, 'max:'.OutboundSettingsData::MAX_RATE_LIMIT],
        ];
    }
}
