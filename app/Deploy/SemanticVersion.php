<?php

declare(strict_types=1);

namespace App\Deploy;

use InvalidArgumentException;

final readonly class SemanticVersion
{
    public const string PATTERN = '/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?$/';

    /**
     * @param  list<int>  $core
     * @param  list<string>  $prerelease
     */
    private function __construct(
        public string $value,
        private array $core,
        private array $prerelease,
    ) {}

    public static function parse(string $value): self
    {
        if (preg_match(self::PATTERN, $value, $matches) !== 1) {
            throw new InvalidArgumentException("Not a semantic version: '{$value}'");
        }

        return new self(
            $value,
            [(int) $matches[1], (int) $matches[2], (int) $matches[3]],
            isset($matches[4]) ? explode('.', $matches[4]) : [],
        );
    }

    public static function isValid(string $value): bool
    {
        return preg_match(self::PATTERN, $value) === 1;
    }

    public function compare(self $other): int
    {
        foreach ([0, 1, 2] as $index) {
            if ($this->core[$index] !== $other->core[$index]) {
                return $this->core[$index] <=> $other->core[$index];
            }
        }

        if ($this->prerelease === [] || $other->prerelease === []) {
            return count($other->prerelease) <=> count($this->prerelease);
        }

        foreach ($this->prerelease as $index => $identifier) {
            if (! isset($other->prerelease[$index])) {
                return 1;
            }

            $result = self::compareIdentifiers($identifier, $other->prerelease[$index]);

            if ($result !== 0) {
                return $result;
            }
        }

        return count($this->prerelease) <=> count($other->prerelease);
    }

    public function equals(self $other): bool
    {
        return $this->compare($other) === 0;
    }

    private static function compareIdentifiers(string $left, string $right): int
    {
        $leftNumeric = ctype_digit($left);
        $rightNumeric = ctype_digit($right);

        return match (true) {
            $leftNumeric && $rightNumeric => (int) $left <=> (int) $right,
            $leftNumeric => -1,
            $rightNumeric => 1,
            default => strcmp($left, $right) <=> 0,
        };
    }
}
