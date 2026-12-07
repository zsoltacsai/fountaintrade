<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Coupons;

use FountainTrade\Billing\Coupons\CouponCode;
use PHPUnit\Framework\TestCase;

final class CouponCodeTest extends TestCase
{
    public function test_a_generated_code_is_long_random_and_displayed_in_groups(): void
    {
        $first = CouponCode::generate();
        $second = CouponCode::generate();

        $this->assertSame(16, strlen($first->normalized));
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{16}$/', $first->normalized);
        $this->assertNotSame($first->normalized, $second->normalized);
        $this->assertMatchesRegularExpression('/^([A-Z2-9]{4}-){3}[A-Z2-9]{4}$/', $first->display());
        $this->assertSame(substr($first->normalized, -4), $first->hint());
        $this->assertSame(64, strlen($first->hash()));
    }

    public function test_input_is_normalised_before_hashing(): void
    {
        $code = CouponCode::generate();
        $typed = strtolower($code->display());

        $parsed = CouponCode::fromInput('  '.$typed.' ');

        $this->assertInstanceOf(CouponCode::class, $parsed);
        $this->assertSame($code->hash(), $parsed->hash());
    }

    public function test_malformed_input_is_not_a_code(): void
    {
        $this->assertNull(CouponCode::fromInput(''));
        $this->assertNull(CouponCode::fromInput('SHORT'));
        $this->assertNull(CouponCode::fromInput('ABCD-EFGH-JKMN-PQR0'));
        $this->assertNull(CouponCode::fromInput(str_repeat('A', 17)));
    }
}
