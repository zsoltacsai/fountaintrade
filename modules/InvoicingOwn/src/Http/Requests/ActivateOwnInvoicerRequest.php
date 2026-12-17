<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ActivateOwnInvoicerRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $declarations = array_values(array_unique([
            ...(array) config('invoicing-own.declarations', []),
            ...array_merge([], ...array_values((array) config('invoicing-own.declarations_by_country', []))),
        ]));

        return [
            'password' => ['required', 'string', 'max:255'],
            'declarations' => ['required', 'array', 'max:'.max(1, count($declarations))],
            'declarations.*' => ['required', 'string', 'max:64', Rule::in($declarations)],
        ];
    }
}
