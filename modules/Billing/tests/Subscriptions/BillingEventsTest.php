<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Tests\Subscriptions;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Events\SubscriptionCanceled;
use FountainTrade\Billing\Events\SubscriptionGranted;
use PHPUnit\Framework\TestCase;

final class BillingEventsTest extends TestCase
{
    public function test_the_audit_context_carries_no_personal_or_secret_data(): void
    {
        $now = CarbonImmutable::parse('2026-12-06 10:00:00');

        $contexts = [
            (new SubscriptionGranted(7, '01k0000000000000000000000a', 'friend', null, null, $now->addMonth(), 3, 'Pilot', $now))->toAuditContext(),
            (new SubscriptionCanceled(7, '01k0000000000000000000000a', 'friend', 'active', 3, 'Ended', $now))->toAuditContext(),
        ];

        foreach ($contexts as $context) {
            $this->assertSame(7, $context['tenant_id']);
            $this->assertSame('01k0000000000000000000000a', $context['subscription_id']);

            foreach (array_keys($context) as $key) {
                $this->assertDoesNotMatchRegularExpression('/mail|name|card|secret|token|password|iban/i', (string) $key);
            }
        }
    }
}
