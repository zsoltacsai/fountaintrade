<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Mail;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Mail\MailDeliveryEvents;
use FountainTrade\Core\Contracts\Mail\MailDeliveryStatus;
use FountainTrade\Core\Contracts\Mail\MailEventOutcome;
use FountainTrade\Core\Contracts\Mail\MailProviderEvent;
use FountainTrade\Core\Contracts\Mail\MailSuppressions;
use FountainTrade\Core\Events\MailDeliveryStatusChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

final class MailDeliveryRecorderTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_event_is_recorded_once_and_announced_with_address_hashes_only(): void
    {
        Event::fake([MailDeliveryStatusChanged::class]);
        $recorder = $this->app->make(MailDeliveryEvents::class);
        $event = $this->event('evt-1', MailDeliveryStatus::Delivered, ['Guest@Example.org', 'guest@example.org']);

        $this->assertSame(MailEventOutcome::Applied, $recorder->record($event));
        $this->assertSame(MailEventOutcome::Duplicate, $recorder->record($event));

        Event::assertDispatchedTimes(MailDeliveryStatusChanged::class, 1);
        Event::assertDispatched(MailDeliveryStatusChanged::class, fn (MailDeliveryStatusChanged $changed): bool => $changed->recipientHashes === [$this->app->make(MailSuppressions::class)->addressHash('guest@example.org')]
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

    public function test_the_status_only_moves_forward_whatever_the_arrival_order(): void
    {
        Event::fake([MailDeliveryStatusChanged::class]);
        $recorder = $this->app->make(MailDeliveryEvents::class);

        $this->assertSame(MailEventOutcome::Applied, $recorder->record($this->event('evt-a', MailDeliveryStatus::Bounced, ['a@example.org'], permanent: true)));
        $this->assertSame(MailEventOutcome::Stale, $recorder->record($this->event('evt-b', MailDeliveryStatus::Delivered, ['a@example.org'])));
        $this->assertSame(MailEventOutcome::Stale, $recorder->record($this->event('evt-c', MailDeliveryStatus::Sent, ['a@example.org'])));
        $this->assertSame(MailEventOutcome::Stale, $recorder->record($this->event('evt-d', MailDeliveryStatus::Bounced, ['a@example.org'], permanent: true)));
        $this->assertSame(MailEventOutcome::Applied, $recorder->record($this->event('evt-e', MailDeliveryStatus::Complained, ['a@example.org'])));

        Event::assertDispatchedTimes(MailDeliveryStatusChanged::class, 2);
        $this->assertSame(5, DB::table('core_mail_events')->count());
    }

    public function test_a_message_walks_the_normal_path_in_order_and_other_messages_are_independent(): void
    {
        Event::fake([MailDeliveryStatusChanged::class]);
        $recorder = $this->app->make(MailDeliveryEvents::class);

        foreach ([MailDeliveryStatus::Sent, MailDeliveryStatus::Delayed, MailDeliveryStatus::Delivered] as $status) {
            $this->assertSame(MailEventOutcome::Applied, $recorder->record($this->event('evt-'.$status->value, $status, ['b@example.org'])));
        }

        $other = new MailProviderEvent('evt-other', 'email-2', null, MailDeliveryStatus::Sent, CarbonImmutable::parse('2026-12-17 10:00:00'));
        $this->assertSame(MailEventOutcome::Applied, $recorder->record($other));
        Event::assertDispatchedTimes(MailDeliveryStatusChanged::class, 4);
    }

    public function test_a_stale_suppressing_event_still_suppresses_the_address(): void
    {
        $recorder = $this->app->make(MailDeliveryEvents::class);

        $recorder->record($this->event('evt-1', MailDeliveryStatus::Bounced, ['s@example.org'], permanent: false));
        $outcome = $recorder->record($this->event('evt-2', MailDeliveryStatus::Suppressed, ['s@example.org']));

        $this->assertSame(MailEventOutcome::Stale, $outcome);
        $this->assertTrue($this->app->make(MailSuppressions::class)->isSuppressed('s@example.org'));
    }

    public function test_the_address_hash_is_keyed_normalized_and_not_a_plain_digest(): void
    {
        $suppressions = $this->app->make(MailSuppressions::class);
        $hash = $suppressions->addressHash('Guest@Example.org ');

        $this->assertSame($hash, $suppressions->addressHash('guest@example.org'));
        $this->assertNotSame(hash('sha256', 'guest@example.org'), $hash);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $hash);

        config(['app.key' => 'base64:'.base64_encode(str_repeat('Z', 32))]);

        $this->assertNotSame($hash, $suppressions->addressHash('guest@example.org'));
    }

    public function test_a_suppression_written_under_a_previous_key_still_matches_until_the_key_is_dropped(): void
    {
        $recorder = $this->app->make(MailDeliveryEvents::class);
        $suppressions = $this->app->make(MailSuppressions::class);
        $oldKey = (string) config('app.key');
        $recorder->record($this->event('evt-1', MailDeliveryStatus::Complained, ['rotated@example.org']));

        config(['app.key' => 'base64:'.base64_encode(str_repeat('R', 32)), 'app.previous_keys' => [$oldKey]]);
        $this->assertTrue($suppressions->isSuppressed('rotated@example.org'));

        config(['app.previous_keys' => []]);
        $this->assertFalse($suppressions->isSuppressed('rotated@example.org'));
    }

    public function test_the_address_hash_needs_an_application_key(): void
    {
        config(['app.key' => '']);

        $this->expectException(RuntimeException::class);

        $this->app->make(MailSuppressions::class)->addressHash('guest@example.org');
    }

    /**
     * @param  list<string>  $recipients
     */
    private function event(string $id, MailDeliveryStatus $status, array $recipients, bool $permanent = false): MailProviderEvent
    {
        return new MailProviderEvent($id, 'email-1', 'delivery-1', $status, CarbonImmutable::parse('2026-12-17 10:00:00'), $recipients, $permanent);
    }
}
