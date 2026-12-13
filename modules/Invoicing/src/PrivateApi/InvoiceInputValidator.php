<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi;

use Illuminate\Contracts\Validation\Factory;
use Illuminate\Support\Str;

final readonly class InvoiceInputValidator
{
    private const array ALLOWED = [
        'external_reference', 'currency', 'expected_totals', 'issue',
        'buyer_name', 'buyer_tax_number', 'buyer_country_code', 'buyer_postal_code', 'buyer_city',
        'buyer_address_line', 'buyer_street', 'buyer_house_number', 'buyer_email', 'buyer_eu_vat_number', 'buyer_taxpayer_status',
        'fulfillment_date', 'due_date', 'payment_method', 'language_code', 'appearance', 'cash_accounting', 'note', 'lines',
    ];

    private const array LINE_ALLOWED = ['description', 'quantity', 'unit_price', 'vat_rate_bp', 'unit', 'vat_rate_code'];

    public function __construct(private Factory $validators) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function validate(array $data): array
    {
        $unknown = [];

        foreach (array_diff(array_keys($data), self::ALLOWED) as $field) {
            $unknown[(string) $field] = 'unknown_field';
        }

        $data = $this->normalize($data);
        $validator = $this->validators->make($data, $this->rules());
        $validator->after(function ($validator) use ($data): void {
            if (isset($data['issue']) && ! is_bool($data['issue'])) {
                $validator->errors()->add('issue', 'boolean');
            }

            $fulfillment = $data['fulfillment_date'] ?? null;
            $due = $data['due_date'] ?? null;

            if ($validator->errors()->isEmpty() && is_string($fulfillment) && is_string($due) && $due < $fulfillment) {
                $validator->errors()->add('due_date', 'before_fulfillment');
            }
        });

        $details = $unknown;

        if ($validator->fails()) {
            foreach ($validator->failed() as $field => $rules) {
                $details[$field] = Str::snake((string) array_key_first($rules));
            }

            foreach ($validator->errors()->keys() as $field) {
                $details[$field] ??= 'invalid';
            }
        }

        if ($details !== []) {
            throw new InvoiceInputInvalid('validation_failed', $details);
        }

        $validated = $validator->validated();

        foreach ($validated['lines'] as $index => $line) {
            if ((int) $line['vat_rate_bp'] === 0 && ($line['vat_rate_code'] ?? null) === null) {
                throw new InvoiceInputInvalid('vat_code_required', ['lines.'.$index.'.vat_rate_code' => 'required']);
            }
        }

        return $validated;
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'external_reference' => ['required', 'string', 'min:1', 'max:80', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'currency' => ['required', 'string', 'size:3', 'alpha:ascii'],
            'expected_totals' => ['nullable', 'array:net,vat,gross'],
            'expected_totals.net' => ['required_with:expected_totals', 'integer'],
            'expected_totals.vat' => ['required_with:expected_totals', 'integer'],
            'expected_totals.gross' => ['required_with:expected_totals', 'integer'],
            'issue' => ['nullable'],
            'buyer_name' => ['required', 'string', 'max:255'],
            'buyer_tax_number' => ['nullable', 'string', 'max:32'],
            'buyer_country_code' => ['required', 'string', 'size:2', 'alpha:ascii'],
            'buyer_postal_code' => ['nullable', 'string', 'max:16'],
            'buyer_city' => ['nullable', 'string', 'max:120'],
            'buyer_address_line' => ['nullable', 'string', 'max:255'],
            'buyer_street' => ['nullable', 'string', 'max:255'],
            'buyer_house_number' => ['nullable', 'string', 'max:32'],
            'buyer_email' => ['nullable', 'string', 'max:255', 'email:rfc'],
            'buyer_eu_vat_number' => ['nullable', 'string', 'max:32', 'regex:/^[A-Z]{2}[0-9A-Z+*.]{2,30}$/'],
            'buyer_taxpayer_status' => ['nullable', 'string', 'in:domestic_taxpayer,other,private_person'],
            'appearance' => ['nullable', 'string', 'in:electronic,paper'],
            'cash_accounting' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
            'fulfillment_date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'payment_method' => ['nullable', 'string', 'in:transfer,cash,card'],
            'language_code' => ['nullable', 'string', 'in:hu,en'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*' => ['array:'.implode(',', self::LINE_ALLOWED)],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'string', 'max:16', 'regex:/^\d{1,9}([.,]\d{1,3})?$/'],
            'lines.*.unit_price' => ['required', 'string', 'max:16', 'regex:/^\d{1,9}([.,]\d{1,2})?$/'],
            'lines.*.vat_rate_bp' => ['required', 'integer', 'between:0,10000'],
            'lines.*.unit' => ['nullable', 'string', 'max:32'],
            'lines.*.vat_rate_code' => ['nullable', 'string', 'max:32', 'regex:/^[a-z][a-z0-9_-]*$/'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        $data = array_intersect_key($data, array_flip(self::ALLOWED));

        foreach ($data as $key => $value) {
            if (is_string($value) && $key !== 'external_reference') {
                $trimmed = trim($value);
                $data[$key] = $trimmed === '' ? null : $trimmed;
            }
        }

        if (is_string($data['buyer_country_code'] ?? null)) {
            $data['buyer_country_code'] = mb_strtoupper($data['buyer_country_code']);
        }

        if (is_string($data['buyer_eu_vat_number'] ?? null)) {
            $data['buyer_eu_vat_number'] = mb_strtoupper($data['buyer_eu_vat_number']);
        }

        if (is_string($data['currency'] ?? null)) {
            $data['currency'] = mb_strtoupper($data['currency']);
        }

        if (is_string($data['language_code'] ?? null)) {
            $data['language_code'] = mb_strtolower($data['language_code']);
        }

        if (is_array($data['lines'] ?? null)) {
            $data['lines'] = array_map(static function (mixed $line): mixed {
                if (! is_array($line)) {
                    return $line;
                }

                foreach (['description', 'unit', 'vat_rate_code'] as $key) {
                    if (is_string($line[$key] ?? null)) {
                        $line[$key] = trim($line[$key]);
                    }
                }

                foreach (['quantity', 'unit_price'] as $key) {
                    if (is_int($line[$key] ?? null)) {
                        $line[$key] = (string) $line[$key];
                    } elseif (is_string($line[$key] ?? null)) {
                        $line[$key] = trim($line[$key]);
                    }
                }

                if (($line['unit'] ?? null) === '') {
                    $line['unit'] = null;
                }

                if (($line['vat_rate_code'] ?? null) === '') {
                    $line['vat_rate_code'] = null;
                }

                return $line;
            }, $data['lines']);
        }

        return $data;
    }
}
