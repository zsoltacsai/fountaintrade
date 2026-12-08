<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Privacy;

use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\PersonalDataEraser;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubject;
use FountainTrade\Pos\Models\Sale;

final readonly class SalePersonalDataEraser implements PersonalDataEraser
{
    public const string RETENTION_BASIS = 'accounting_records';

    public function supports(string $subjectType): bool
    {
        return $subjectType === SalePersonalDataSource::SUBJECT_TYPE;
    }

    public function priority(): int
    {
        return 50;
    }

    public function erase(PersonalDataSubject $subject): ErasureOutcome
    {
        $sales = Sale::query()->where('customer_id', $subject->id);
        $retained = (clone $sales)->count();
        $cleared = (clone $sales)->whereNotNull('note')->update(['note' => null]);

        return new ErasureOutcome(
            'pos_sales',
            anonymized: $cleared,
            retained: $retained,
            retentionBasis: $retained > 0 ? self::RETENTION_BASIS : null,
        );
    }
}
