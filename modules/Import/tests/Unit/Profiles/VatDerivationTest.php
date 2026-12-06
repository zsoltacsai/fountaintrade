<?php

declare(strict_types=1);

namespace FountainTrade\Import\Tests\Unit\Profiles;

use FountainTrade\Import\Profiles\VatDerivation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VatDerivationTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string|null, string|null}>
     */
    public static function cases(): iterable
    {
        yield 'standard rate' => ['1000', '1270', '27', null];
        yield 'reduced rate' => ['1000', '1180', '18', null];
        yield 'lowest rate' => ['2000', '2100', '5', null];
        yield 'net rounded to whole forints' => ['79', '100', '27', null];
        yield 'decimal prices' => ['78.7402', '100', '27', null];
        yield 'one forint off is tolerated' => ['1000', '1271', '27', null];
        yield 'two forints off is not' => ['1000', '1272', null, 'vat_ratio_mismatch'];
        yield 'ratio of no allowed rate' => ['1000', '1500', null, 'vat_ratio_mismatch'];
        yield 'equal prices are not guessed as zero rate' => ['1000', '1000', null, 'vat_ratio_mismatch'];
        yield 'zero net with gross' => ['0', '500', null, 'vat_ratio_mismatch'];
        yield 'both zero' => ['0', '0', null, 'vat_rate_underivable'];
        yield 'low prices fit more than one rate' => ['1', '1', null, 'vat_rate_ambiguous'];
        yield 'negative net is left to the target' => ['-5', '100', null, null];
        yield 'not a number' => ['abc', '100', null, 'vat_ratio_mismatch'];
        yield 'too large number' => ['9999999999999999', '100', null, 'vat_ratio_mismatch'];
    }

    #[DataProvider('cases')]
    public function test_it_derives_the_vat_rate_from_the_price_ratio(string $net, string $gross, ?string $rate, ?string $issue): void
    {
        $result = VatDerivation::from($net, $gross, ['27', '18', '5'], '1');

        $this->assertSame($rate, $result->rate);
        $this->assertSame($issue, $result->issue);
        $this->assertSame(in_array($issue, ['vat_ratio_mismatch', 'vat_rate_ambiguous'], true), $result->error);
    }
}
