<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Http\Requests;

use FountainTrade\Purchasing\Services\SupplierRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class UpdateSupplierRequest extends FormRequest
{
    use NormalizesSupplierInput;

    public function authorize(): bool
    {
        return Gate::allows('purchasing.manage');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return app(SupplierRules::class)->rules();
    }
}
