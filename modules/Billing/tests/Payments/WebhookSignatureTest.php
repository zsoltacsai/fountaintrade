<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Payments;

use FountainTrade\Billing\Payments\WebhookSignature;
use PHPUnit\Framework\TestCase;

final class WebhookSignatureTest extends TestCase
{
    private const int NOW = 1_800_000_000;

    public function test_a_valid_signature_inside_the_tolerance_is_accepted(): void
    {
        $signature = new WebhookSignature;
        $header = $signature->sign('{"a":1}', 'secret', self::NOW - 120);

        $this->assertTrue($signature->verify('{"a":1}', $header, ['secret'], self::NOW));
    }

    public function test_a_stale_or_future_timestamp_is_rejected(): void
    {
        $signature = new WebhookSignature;

        $this->assertFalse($signature->verify('{}', $signature->sign('{}', 'secret', self::NOW - 301), ['secret'], self::NOW));
        $this->assertFalse($signature->verify('{}', $signature->sign('{}', 'secret', self::NOW + 301), ['secret'], self::NOW));
        $this->assertTrue($signature->verify('{}', $signature->sign('{}', 'secret', self::NOW - 300), ['secret'], self::NOW));
    }

    public function test_a_changed_body_or_a_wrong_secret_is_rejected(): void
    {
        $signature = new WebhookSignature;
        $header = $signature->sign('{"a":1}', 'secret', self::NOW);

        $this->assertFalse($signature->verify('{"a":2}', $header, ['secret'], self::NOW));
        $this->assertFalse($signature->verify('{"a":1}', $header, ['other'], self::NOW));
    }

    public function test_either_secret_is_accepted_during_a_rotation_and_missing_secrets_fail_closed(): void
    {
        $signature = new WebhookSignature;
        $header = $signature->sign('{}', 'old', self::NOW);

        $this->assertTrue($signature->verify('{}', $header, ['new', 'old'], self::NOW));
        $this->assertFalse($signature->verify('{}', $header, [], self::NOW));
        $this->assertFalse($signature->verify('{}', $header, [''], self::NOW));
    }

    public function test_malformed_headers_are_rejected(): void
    {
        $signature = new WebhookSignature;

        foreach ([null, '', 'garbage', 't=abc,v1=ff', 'v1=ff', 't='.self::NOW] as $header) {
            $this->assertFalse($signature->verify('{}', $header, ['secret'], self::NOW));
        }
    }
}
