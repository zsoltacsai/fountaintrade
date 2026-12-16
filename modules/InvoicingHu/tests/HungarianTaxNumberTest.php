<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests;

use FountainTrade\InvoicingHu\Profile\HungarianTaxNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HungarianTaxNumberTest extends TestCase
{
    /**
     * @return array<string, array{string, ?string}>
     */
    public static function numbers(): array
    {
        return [
            'dashed valid' => ['12345676-2-42', null],
            'compact valid' => ['12345676242', null],
            'second valid' => ['98765434-2-13', null],
            'wrong check digit' => ['12345678-2-42', HungarianTaxNumber::CHECK_DIGIT],
            'letters' => ['1234567A-2-42', HungarianTaxNumber::FORMAT],
            'too short' => ['1234567-2-42', HungarianTaxNumber::FORMAT],
            'vat code zero' => ['12345676-0-42', HungarianTaxNumber::FORMAT],
            'vat code six' => ['12345676-6-42', HungarianTaxNumber::FORMAT],
            'blank' => ['', HungarianTaxNumber::FORMAT],
            'eu vat number' => ['HU12345676', HungarianTaxNumber::FORMAT],
        ];
    }

    #[DataProvider('numbers')]
    public function test_the_tax_number_is_checked_for_format_and_check_digit(string $number, ?string $failure): void
    {
        $this->assertSame($failure, HungarianTaxNumber::failure($number));
    }

    public function test_a_valid_number_is_normalised_to_the_dashed_form(): void
    {
        $this->assertSame('12345676-2-42', HungarianTaxNumber::normalize(' 12345676242 '));
        $this->assertNull(HungarianTaxNumber::normalize('nope'));
    }
}
