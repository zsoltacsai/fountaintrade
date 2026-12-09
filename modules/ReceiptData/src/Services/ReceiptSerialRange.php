<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

final class ReceiptSerialRange
{
    private const string PATTERN = '/\A(?<prefix>[A-Za-z][A-Za-z0-9]*(?:-[A-Za-z0-9]+)*-)(?<number>\d{1,18})\z/';

    /** @var list<string> */
    private array $serials = [];

    public function add(?string $serial): bool
    {
        if ($serial === null || preg_match(self::PATTERN, $serial) !== 1) {
            return false;
        }

        $this->serials[] = $serial;

        return true;
    }

    public function start(): ?string
    {
        if ($this->serials === []) {
            return null;
        }

        $prefixes = [];
        $firstSerial = null;
        $firstNumber = null;

        foreach ($this->serials as $serial) {
            if (preg_match(self::PATTERN, $serial, $parts) !== 1) {
                continue;
            }

            $prefixes[$parts['prefix']] = true;

            if ($firstNumber === null || $this->compare($parts['number'], $firstNumber) < 0) {
                $firstSerial = $serial;
                $firstNumber = $parts['number'];
            }
        }

        return count($prefixes) === 1 ? $firstSerial : null;
    }

    private function compare(string $left, string $right): int
    {
        $left = ltrim($left, '0');
        $right = ltrim($right, '0');

        return [strlen($left), $left] <=> [strlen($right), $right];
    }
}
