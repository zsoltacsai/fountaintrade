<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http\Requests;

use FountainTrade\Purchasing\Services\SupplierRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateSupplierRequest extends FormRequest
{
    use NormalizesSupplierInput;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return app(SupplierRules::class)->rules();
    }
}
