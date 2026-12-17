<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class SendInvoiceDeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'recipients' => ['required', 'array', 'min:1', 'max:20'],
            'recipients.*' => ['required', 'string', 'max:254'],
            'message' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
