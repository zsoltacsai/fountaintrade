<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use InvalidArgumentException;

final readonly class NumberingRules
{
    public function __construct(
        public bool $gaplessRequired,
        public string $allowedPattern,
        public int $maxLength,
        public bool $sharedSeriesForAllTypes,
    ) {
        if ($maxLength < 1 || ! self::isValidPattern($allowedPattern)) {
            throw new InvalidArgumentException('Invalid numbering rules.');
        }
    }

    public function accepts(string $documentNumber): bool
    {
        return $documentNumber !== ''
            && trim($documentNumber) === $documentNumber
            && mb_strlen($documentNumber) <= $this->maxLength
            && preg_match($this->allowedPattern, $documentNumber) === 1;
    }

    private static function isValidPattern(string $pattern): bool
    {
        set_error_handler(static fn (): bool => true);

        try {
            return preg_match($pattern, '') !== false;
        } finally {
            restore_error_handler();
        }
    }
}
