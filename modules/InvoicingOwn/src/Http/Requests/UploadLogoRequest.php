<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class UploadLogoRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'logo' => ['required', 'file', 'max:'.intdiv((int) config('invoicing-own.branding.logo_max_upload_bytes'), 1024)],
        ];
    }
}
