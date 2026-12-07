<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Requests;

use Closure;
use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Prices\PriceListPolicy;
use FountainTrade\Billing\Prices\PriceMatrix;
use FountainTrade\Core\Contracts\Money\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Throwable;

final class StorePriceVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'prices' => ['required', 'array'],
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $matrix = $this->container->make(PriceMatrix::class);
            $policy = $this->container->make(PriceListPolicy::class);
            $prices = $this->input('prices');

            foreach ($matrix->items() as $item) {
                foreach ($matrix->currencies() as $currency) {
                    foreach (BillingCycle::cases() as $cycle) {
                        $value = is_array($prices) ? ($prices[$item['key']][$currency][$cycle->value] ?? null) : null;
                        $field = sprintf('prices.%s.%s.%s', $item['key'], $currency, $cycle->value);

                        if (! is_string($value) || preg_match('/^\d{1,8}(\.\d{1,2})?$/', $value) !== 1) {
                            $validator->errors()->add($field, __('billing::prices.errors.amount'));

                            continue;
                        }

                        try {
                            $minor = Money::ofMajor($value, $currency)->minorAmount();
                        } catch (Throwable) {
                            $validator->errors()->add($field, __('billing::prices.errors.amount'));

                            continue;
                        }

                        if (! $policy->endingIsValid($item['type'], $cycle, $currency, $minor)) {
                            $validator->errors()->add($field, __('billing::prices.errors.ending'));
                        }
                    }
                }
            }
        }];
    }

    /**
     * @return array<string, array<string, array<string, string>>>
     */
    public function matrix(): array
    {
        $result = [];
        $prices = $this->validated('prices');
        $matrix = $this->container->make(PriceMatrix::class);

        foreach ($matrix->items() as $item) {
            foreach ($matrix->currencies() as $currency) {
                foreach (BillingCycle::cases() as $cycle) {
                    $result[$item['key']][$currency][$cycle->value] = (string) $prices[$item['key']][$currency][$cycle->value];
                }
            }
        }

        return $result;
    }
}
