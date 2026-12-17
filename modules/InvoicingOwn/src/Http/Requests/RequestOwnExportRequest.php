<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Http\Requests;

use FountainTrade\InvoicingOwn\Models\OwnExport;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RequestOwnExportRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in([OwnExport::TYPE_TAX_AUDIT, OwnExport::TYPE_PDF_BUNDLE])],
            'range_kind' => ['required', 'string', Rule::in(['date', 'number'])],
            'from' => ['required', 'string', 'max:64'],
            'to' => ['required', 'string', 'max:64'],
            'include_private_buyer_data' => ['sometimes', 'boolean'],
        ];
    }
}
