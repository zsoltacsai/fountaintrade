<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Http\Requests;

use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Reports\Reports\ReportPeriod;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use InvalidArgumentException;

final class ReportPeriodRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            try {
                $this->period();
            } catch (InvalidArgumentException) {
                $validator->errors()->add('from', __('reports::reports.errors.invalid_period'));
            }
        });
    }

    public function period(): ReportPeriod
    {
        $from = $this->input('from');
        $to = $this->input('to');

        return ReportPeriod::fromInput(
            is_string($from) ? $from : null,
            is_string($to) ? $to : null,
            app(TenantTimezone::class)->current(),
        );
    }
}
