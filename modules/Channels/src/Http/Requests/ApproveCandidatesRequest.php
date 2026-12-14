<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Requests;

use FountainTrade\Channels\Services\LinkWizard;
use Illuminate\Foundation\Http\FormRequest;

final class ApproveCandidatesRequest extends FormRequest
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
            'candidate_ids' => ['nullable', 'array', 'min:1', 'max:'.LinkWizard::MAX_SELECTION],
            'candidate_ids.*' => ['integer', 'min:1'],
        ];
    }
}
