<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Support;

use FountainTrade\Manufacturing\Contracts\InvalidProduction;

final class Requirement
{
    private const int MAX_MILLIS = 999_999_999_999;

    public static function proratedMillis(int $requiredMillis, int $processedMillis, int $plannedMillis): int
    {
        if ($processedMillis <= 0 || $plannedMillis <= 0) {
            return 0;
        }

        $numerator = bcmul((string) $requiredMillis, (string) $processedMillis);
        $ceiling = bcdiv(bcadd($numerator, bcsub((string) $plannedMillis, '1')), (string) $plannedMillis, 0);

        if (bccomp($ceiling, (string) self::MAX_MILLIS) > 0) {
            throw InvalidProduction::amountTooLarge();
        }

        return (int) $ceiling;
    }

    public static function grossMillis(int $lineMillis, int $plannedMillis, int $outputMillis, int $lossBasisPoints): int
    {
        $numerator = bcmul(bcmul((string) $lineMillis, (string) $plannedMillis), (string) (10_000 + $lossBasisPoints));
        $denominator = bcmul((string) $outputMillis, '10000');
        $ceiling = bcdiv(bcadd($numerator, bcsub($denominator, '1')), $denominator, 0);

        if (bccomp($ceiling, (string) self::MAX_MILLIS) > 0) {
            throw InvalidProduction::amountTooLarge();
        }

        return (int) $ceiling;
    }
}
