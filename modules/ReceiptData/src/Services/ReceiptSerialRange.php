<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

final class ReceiptSerialRange
{
    private const string PATTERN = '/\A(?<prefix>[A-Za-z]+-)(?<number>\d{1,18})\z/';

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
        $first = null;

        foreach ($this->serials as $serial) {
            preg_match(self::PATTERN, $serial, $parts);
            $prefixes[$parts['prefix']] = true;
            $number = $parts['number'];

            if ($first === null || $this->compare($number, $first['number']) < 0) {
                $first = ['serial' => $serial, 'number' => $number];
            }
        }

        return count($prefixes) === 1 && $first !== null ? $first['serial'] : null;
    }

    private function compare(string $left, string $right): int
    {
        $left = ltrim($left, '0');
        $right = ltrim($right, '0');

        return [strlen($left), $left] <=> [strlen($right), $right];
    }
}
