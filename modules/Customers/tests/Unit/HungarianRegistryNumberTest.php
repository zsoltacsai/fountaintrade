<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Tests\Unit;

use FountainTrade\Customers\Services\HungarianRegistryNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HungarianRegistryNumberTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function registryNumbers(): iterable
    {
        yield 'telekom' => ['10773381', true];
        yield 'otp' => ['10537914', true];
        yield 'round number with a wrong check digit' => ['10000009', false];
        yield 'round number with the right check digit' => ['10000001', true];
        yield 'sequence' => ['12345676', true];
        yield 'sequence with a wrong check digit' => ['12345678', false];
        yield 'one digit off' => ['10773382', false];
        yield 'too short' => ['1077338', false];
        yield 'too long' => ['107733811', false];
        yield 'letters' => ['1077338A', false];
        yield 'empty' => ['', false];
    }

    #[DataProvider('registryNumbers')]
    public function test_the_check_digit_is_verified(string $digits, bool $valid): void
    {
        $this->assertSame($valid, HungarianRegistryNumber::isValid($digits));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function keys(): iterable
    {
        yield 'domestic eleven digits' => ['10773381244', '10773381'];
        yield 'community number' => ['HU10773381', '10773381'];
        yield 'foreign number' => ['DE123456789', null];
        yield 'ten digits' => ['1077338124', null];
        yield 'community number with a suffix' => ['HU10773381244', null];
    }

    #[DataProvider('keys')]
    public function test_the_registry_number_is_taken_from_the_key(string $key, ?string $expected): void
    {
        $this->assertSame($expected, HungarianRegistryNumber::fromTaxNumberKey($key));
    }
}
