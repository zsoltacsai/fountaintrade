<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Privacy;

use FountainTrade\Core\Contracts\Privacy\PersonalDataExport;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSource;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubject;
use FountainTrade\Pos\Models\Sale;

final readonly class SalePersonalDataSource implements PersonalDataSource
{
    public const string SUBJECT_TYPE = 'customer';

    public function supports(string $subjectType): bool
    {
        return $subjectType === self::SUBJECT_TYPE;
    }

    public function exists(PersonalDataSubject $subject): bool
    {
        return false;
    }

    public function collect(PersonalDataSubject $subject): PersonalDataExport
    {
        $records = Sale::query()
            ->where('customer_id', $subject->id)
            ->orderBy('completed_at')
            ->orderBy('id')
            ->get()
            ->map(static fn (Sale $sale): array => [
                'id' => $sale->id,
                'receipt_number' => $sale->receipt_number,
                'completed_at' => $sale->completed_at->toIso8601String(),
                'currency_code' => $sale->currency_code,
                'payment_method' => $sale->payment_method->value,
                'gross_total' => $sale->gross_total,
                'note' => $sale->note,
            ])
            ->all();

        return new PersonalDataExport('pos_sales', array_values($records));
    }
}
