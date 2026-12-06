<?php

declare(strict_types=1);

namespace FountainTrade\Import\Profiles;

final readonly class VatDerivation
{
    public function __construct(
        public ?string $rate,
        public ?string $issue = null,
        public bool $error = false,
    ) {}

    /**
     * @param  list<string>  $rates
     */
    public static function from(string $net, string $gross, array $rates, string $tolerance): self
    {
        $netScaled = self::scaled($net);
        $grossScaled = self::scaled($gross);
        $toleranceScaled = self::scaled($tolerance);

        if ($netScaled === null || $grossScaled === null || $toleranceScaled === null) {
            return new self(null, 'vat_ratio_mismatch', true);
        }

        if ($netScaled < 0 || $grossScaled < 0) {
            return new self(null);
        }

        if ($netScaled === 0 && $grossScaled === 0) {
            return new self(null, 'vat_rate_underivable');
        }

        $matching = [];

        foreach ($rates as $rate) {
            $expected = intdiv($netScaled * (100 + (int) $rate) + 50, 100);

            if (abs($grossScaled - $expected) <= $toleranceScaled) {
                $matching[] = $rate;
            }
        }

        return match (count($matching)) {
            1 => new self($matching[0]),
            0 => new self(null, 'vat_ratio_mismatch', true),
            default => new self(null, 'vat_rate_ambiguous', true),
        };
    }

    private static function scaled(string $value): ?int
    {
        if (preg_match('/^([+-]?)(\d{1,12})(?:\.(\d+))?$/', $value, $matches) !== 1) {
            return null;
        }

        $fraction = str_pad(substr($matches[3] ?? '', 0, 5), 5, '0');
        $units = ((int) $matches[2]) * 10000 + intdiv((int) substr($fraction, 0, 4) * 10 + (int) $fraction[4] + 5, 10);

        return $matches[1] === '-' ? -$units : $units;
    }
}
