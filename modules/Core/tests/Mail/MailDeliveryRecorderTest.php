<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Mail;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Mail\MailDeliveryEvents;
use FountainTrade\Core\Contracts\Mail\MailDeliveryStatus;
use FountainTrade\Core\Contracts\Mail\MailProviderEvent;
use FountainTrade\Core\Contracts\Mail\MailSuppressions;
use FountainTrade\Core\Events\MailDeliveryStatusChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

final class MailDeliveryRecorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_event_is_recorded_once_and_announced_with_address_hashes_only(): void
    {
        Event::fake([MailDeliveryStatusChanged::class]);
        $recorder = $this->app->make(MailDeliveryEvents::class);
        $event = $this->event('evt-1', MailDeliveryStatus::Delivered, ['Guest@Example.org', 'guest@example.org']);

        $this->assertTrue($recorder->record($event));
        $this->assertFalse($recorder->record($event));

        Event::assertDispatchedTimes(MailDeliveryStatusChanged::class, 1);
        Event::assertDispatched(MailDeliveryStatusChanged::class, fn (MailDeliveryStatusChanged $changed): bool => $changed->recipientHashes === [hash('sha256', 'guest@example.org')]
            && $changed->reference === 'delivery-1'
            && $changed->toAuditContext() === ['provider_message_id' => 'email-1', 'reference' => 'delivery-1', 'status' => 'delivered', 'permanent' => false]);
        $this->assertSame(1, DB::table('core_mail_events')->count());
    }

    public function test_only_final_failures_suppress_an_address(): void
    {
        $recorder = $this->app->make(MailDeliveryEvents::class);
        $suppressions = $this->app->make(MailSuppressions::class);

        $recorder->record($this->event('evt-sent', MailDeliveryStatus::Sent, ['a@example.org']));
        $recorder->record($this->event('evt-delayed', MailDeliveryStatus::Delayed, ['b@example.org']));
        $recorder->record($this->event('evt-soft', MailDeliveryStatus::Bounced, ['c@example.org'], permanent: false));
        $recorder->record($this->event('evt-hard', MailDeliveryStatus::Bounced, ['d@example.org'], permanent: true));
        $recorder->record($this->event('evt-spam', MailDeliveryStatus::Complained, ['e@example.org']));
        $recorder->record($this->event('evt-supp', MailDeliveryStatus::Suppressed, ['f@example.org']));

        foreach (['a', 'b', 'c'] as $local) {
            $this->assertFalse($suppressions->isSuppressed($local.'@example.org'));
        }

        foreach (['d', 'e', 'f'] as $local) {
            $this->assertTrue($suppressions->isSuppressed(strtoupper($local).'@example.org '));
        }

        $this->assertSame(3, DB::table('core_mail_suppressions')->count());
    }

    public function test_a_second_failure_for_a_suppressed_address_keeps_the_first_row(): void
    {
        $recorder = $this->app->make(MailDeliveryEvents::class);

        $recorder->record($this->event('evt-1', MailDeliveryStatus::Complained, ['x@example.org']));
        $recorder->record($this->event('evt-2', MailDeliveryStatus::Bounced, ['x@example.org'], permanent: true));

        $this->assertSame(1, DB::table('core_mail_suppressions')->count());
        $this->assertSame('complained', DB::table('core_mail_suppressions')->value('reason'));
    }

    /**
     * @param  list<string>  $recipients
     */
    private function event(string $id, MailDeliveryStatus $status, array $recipients, bool $permanent = false): MailProviderEvent
    {
        return new MailProviderEvent($id, 'email-1', 'delivery-1', $status, CarbonImmutable::parse('2026-12-17 10:00:00'), $recipients, $permanent);
    }
}
