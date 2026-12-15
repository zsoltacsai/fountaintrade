<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Services;

use FountainTrade\Core\Contracts\Vat\VatTreatment;

final class BillingoVatCodeRules
{
    public const array CODES = [
        '0%', '1%', '10%', '11%', '12%', '13%', '13,5%', '14%', '15%', '16%', '17%', '18%', '19%',
        '2%', '20%', '21%', '22%', '23%', '24%', '25%', '25,5%', '26%', '27%', '3%', '4%', '5%',
        '5,5%', '6%', '7%', '7,7%', '8%', '8,1%', '9%', '9,5%', 'AAM', 'AM', 'EU', 'EUK', 'F.AFA',
        'FAD', 'K.AFA', 'MAA', 'TAM', 'ÁKK', 'ÁTHK',
    ];

    public static function isKnown(string $billingoCode): bool
    {
        return in_array($billingoCode, self::CODES, true);
    }

    public static function matches(string $billingoCode, int $rateBasisPoints, ?VatTreatment $treatment = null): bool
    {
        if (! self::isKnown($billingoCode)) {
            return false;
        }

        $percentBasisPoints = self::percentBasisPoints($billingoCode);

        if ($percentBasisPoints !== null) {
            return $percentBasisPoints === $rateBasisPoints
                && ($rateBasisPoints === 0 || $treatment === null || in_array($treatment, [VatTreatment::Standard, VatTreatment::Reduced], true));
        }

        return $rateBasisPoints === 0
            && ($treatment === null || ! in_array($treatment, [VatTreatment::Standard, VatTreatment::Reduced], true));
    }

    private static function percentBasisPoints(string $billingoCode): ?int
    {
        if (preg_match('/^(\d{1,2})(?:,(\d))?%$/D', $billingoCode, $parts) !== 1) {
            return null;
        }

        return ((int) $parts[1]) * 100 + (int) ($parts[2] ?? 0) * 10;
    }
}
