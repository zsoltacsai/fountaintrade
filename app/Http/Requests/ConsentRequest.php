<?php

declare(strict_types=1);

namespace App\Http\Requests;

use FountainTrade\Core\Contracts\Privacy\ConsentCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class ConsentRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'categories' => ['required', 'array'],
            'categories.necessary' => ['sometimes', 'boolean'],
            'categories.analytics' => ['sometimes', 'boolean'],
            'categories.marketing' => ['sometimes', 'boolean'],
            'source' => ['sometimes', 'string', 'in:banner,settings'],
        ];
    }

    /**
     * @return array<string, bool>
     */
    public function categories(): array
    {
        $input = $this->input('categories');
        $input = is_array($input) ? $input : [];

        $categories = [];

        foreach (ConsentCategory::cases() as $category) {
            $categories[$category->value] = (bool) ($input[$category->value] ?? false);
        }

        return $categories;
    }
}
