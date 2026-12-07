<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Coupons;

final readonly class CouponCode
{
    private const string ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const int LENGTH = 16;

    private function __construct(
        public string $normalized,
    ) {}

    public static function generate(): self
    {
        $bytes = random_bytes(self::LENGTH);
        $code = '';

        for ($index = 0; $index < self::LENGTH; $index++) {
            $code .= self::ALPHABET[ord($bytes[$index]) % strlen(self::ALPHABET)];
        }

        return new self($code);
    }

    public static function fromInput(string $input): ?self
    {
        $normalized = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $input));

        if (strlen($normalized) !== self::LENGTH || strspn($normalized, self::ALPHABET) !== self::LENGTH) {
            return null;
        }

        return new self($normalized);
    }

    public static function hashOf(string $normalized): string
    {
        return hash('sha256', $normalized);
    }

    public function hash(): string
    {
        return self::hashOf($this->normalized);
    }

    public function hint(): string
    {
        return substr($this->normalized, -4);
    }

    public function display(): string
    {
        return implode('-', str_split($this->normalized, 4));
    }
}
