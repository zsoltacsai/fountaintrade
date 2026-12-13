<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Requests;

use FountainTrade\Channels\Services\Connections;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReasonRequest extends FormRequest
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
        $reasons = $this->routeIs('channels.connections.revoke') ? Connections::REVOKE_REASONS : Connections::PAUSE_REASONS;

        return [
            'reason' => ['required', 'string', Rule::in($reasons)],
        ];
    }
}
