<?php

declare(strict_types=1);

namespace Tests\Feature\Mail;

use FountainTrade\Core\Contracts\Mail\MailDeliveryStatus;
use FountainTrade\Core\Contracts\Mail\MailSuppressions;
use FountainTrade\Core\Events\MailDeliveryStatusChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

final class ResendWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const string RAW_SECRET = 'webhook-signing-secret-sentinel';

    private TestHandler $log;

    protected function setUp(): void
    {
        parent::setUp();

        $this->log = new TestHandler;
        $this->app->instance(LoggerInterface::class, new Logger('test', [$this->log]));
        config(['services.resend.webhook_secret' => 'whsec_'.base64_encode(self::RAW_SECRET), 'services.resend.webhook_tolerance' => 300]);
    }

    public function test_a_valid_signature_records_the_event_and_announces_the_status_change(): void
    {
        Event::fake([MailDeliveryStatusChanged::class]);

        $this->deliver($this->body('email.delivered', ['tags' => ['reference' => 'delivery-17']]), 'msg_evt_1')->assertOk()->assertJson(['status' => 'recorded']);

        Event::assertDispatched(MailDeliveryStatusChanged::class, fn (MailDeliveryStatusChanged $event): bool => $event->providerMessageId === 'email-1'
            && $event->reference === 'delivery-17'
            && $event->status === MailDeliveryStatus::Delivered
            && $event->providerEventId === 'msg_evt_1'
            && $event->recipientHashes === [$this->app->make(MailSuppressions::class)->addressHash('guest@example.org')]);
        $this->assertSame(1, DB::table('core_mail_events')->where('provider_event_id', 'msg_evt_1')->count());
    }

    public function test_the_same_event_delivered_twice_acts_once(): void
    {
        Event::fake([MailDeliveryStatusChanged::class]);
        $body = $this->body('email.delivered');

        $this->deliver($body, 'msg_evt_dup')->assertOk()->assertJson(['status' => 'recorded']);
        $this->deliver($body, 'msg_evt_dup')->assertOk()->assertJson(['status' => 'duplicate']);

        Event::assertDispatchedTimes(MailDeliveryStatusChanged::class, 1);
        $this->assertSame(1, DB::table('core_mail_events')->count());
    }

    /**
     * @return array<string, array{string, MailDeliveryStatus}>
     */
    public static function knownTypes(): array
    {
        return [
            'sent' => ['email.sent', MailDeliveryStatus::Sent],
            'delivered' => ['email.delivered', MailDeliveryStatus::Delivered],
            'delayed' => ['email.delivery_delayed', MailDeliveryStatus::Delayed],
            'bounced' => ['email.bounced', MailDeliveryStatus::Bounced],
            'complained' => ['email.complained', MailDeliveryStatus::Complained],
            'failed' => ['email.failed', MailDeliveryStatus::Failed],
            'suppressed' => ['email.suppressed', MailDeliveryStatus::Suppressed],
        ];
    }

    #[DataProvider('knownTypes')]
    public function test_every_known_event_type_maps_to_its_status(string $type, MailDeliveryStatus $status): void
    {
        Event::fake([MailDeliveryStatusChanged::class]);

        $this->deliver($this->body($type), 'msg_evt_'.$status->value)->assertOk()->assertJson(['status' => 'recorded']);

        Event::assertDispatched(MailDeliveryStatusChanged::class, fn (MailDeliveryStatusChanged $event): bool => $event->status === $status);
    }

    public function test_an_unknown_event_type_is_logged_and_ignored(): void
    {
        Event::fake([MailDeliveryStatusChanged::class]);

        $this->deliver($this->body('email.opened'), 'msg_evt_open')->assertOk()->assertJson(['status' => 'ignored']);

        Event::assertNotDispatched(MailDeliveryStatusChanged::class);
        $this->assertSame(0, DB::table('core_mail_events')->count());
        $this->assertTrue($this->log->hasInfoThatContains('mail.webhook.ignored'));
        $this->assertSame('email.opened', $this->log->getRecords()[0]->context['type']);
    }

    public function test_a_permanent_bounce_and_a_complaint_suppress_the_address_without_storing_it(): void
    {
        $this->deliver($this->body('email.bounced', ['bounce' => ['type' => 'Permanent', 'subType' => 'General'], 'to' => ['Hard.Bounce@Example.org']]), 'msg_evt_hard')->assertOk();
        $this->deliver($this->body('email.complained', ['to' => ['spam@example.org']]), 'msg_evt_spam')->assertOk();
        $this->deliver($this->body('email.bounced', ['bounce' => ['type' => 'Transient', 'subType' => 'MailboxFull'], 'to' => ['soft@example.org']]), 'msg_evt_soft')->assertOk();

        $suppressions = $this->app->make(MailSuppressions::class);

        $this->assertTrue($suppressions->isSuppressed('hard.bounce@example.org'));
        $this->assertTrue($suppressions->isSuppressed('spam@example.org'));
        $this->assertFalse($suppressions->isSuppressed('soft@example.org'));
        $this->assertFalse($suppressions->isSuppressed('guest@example.org'));
        $stored = json_encode([DB::table('core_mail_suppressions')->get(), DB::table('core_mail_events')->get()], JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('example.org', $stored);
    }

    public function test_a_wrong_signature_is_rejected_without_a_trace(): void
    {
        Event::fake([MailDeliveryStatusChanged::class]);
        $body = $this->body('email.delivered');

        $this->call('POST', $this->url(), [], [], [], $this->server('msg_evt_bad', (string) now()->getTimestamp(), 'v1,'.base64_encode('wrong')), $body)->assertStatus(400);
        $this->deliver($body.' ', 'msg_evt_tamper', signedBody: $body)->assertStatus(400);

        Event::assertNotDispatched(MailDeliveryStatusChanged::class);
        $this->assertSame(0, DB::table('core_mail_events')->count());
    }

    public function test_missing_headers_are_rejected(): void
    {
        Event::fake([MailDeliveryStatusChanged::class]);

        $this->call('POST', $this->url(), [], [], [], ['CONTENT_TYPE' => 'application/json'], $this->body('email.delivered'))->assertStatus(400);

        Event::assertNotDispatched(MailDeliveryStatusChanged::class);
        $this->assertSame(0, DB::table('core_mail_events')->count());
    }

    public function test_a_timestamp_outside_the_window_is_rejected_even_with_a_valid_signature(): void
    {
        Event::fake([MailDeliveryStatusChanged::class]);
        $body = $this->body('email.delivered');

        $this->deliver($body, 'msg_evt_old', now()->subSeconds(301)->getTimestamp())->assertStatus(400);
        $this->deliver($body, 'msg_evt_future', now()->addSeconds(301)->getTimestamp())->assertStatus(400);
        $this->deliver($body, 'msg_evt_edge', now()->subSeconds(200)->getTimestamp())->assertOk();

        Event::assertDispatchedTimes(MailDeliveryStatusChanged::class, 1);
    }

    public function test_a_signed_but_malformed_body_is_rejected(): void
    {
        $this->deliver('not json', 'msg_evt_junk')->assertStatus(400);
        $this->assertSame(0, DB::table('core_mail_events')->count());
    }

    public function test_a_late_delivered_event_after_a_bounce_does_not_move_the_status_back(): void
    {
        Event::fake([MailDeliveryStatusChanged::class]);

        $this->deliver($this->body('email.bounced', ['bounce' => ['type' => 'Permanent', 'subType' => 'General']]), 'msg_evt_order_1')->assertOk()->assertJson(['status' => 'recorded']);
        $this->deliver($this->body('email.delivered'), 'msg_evt_order_2')->assertOk()->assertJson(['status' => 'stale']);

        Event::assertDispatchedTimes(MailDeliveryStatusChanged::class, 1);
        Event::assertDispatched(MailDeliveryStatusChanged::class, fn (MailDeliveryStatusChanged $event): bool => $event->status === MailDeliveryStatus::Bounced);
        $this->assertSame(2, DB::table('core_mail_events')->count());
    }

    public function test_a_known_event_type_with_a_broken_payload_is_rejected_so_that_the_provider_retries(): void
    {
        Event::fake([MailDeliveryStatusChanged::class]);
        $now = now()->toIso8601String();

        foreach ([
            'no data' => json_encode(['type' => 'email.delivered', 'created_at' => $now], JSON_THROW_ON_ERROR),
            'data is not an object' => json_encode(['type' => 'email.bounced', 'data' => 'oops'], JSON_THROW_ON_ERROR),
            'no email id' => json_encode(['type' => 'email.delivered', 'data' => ['to' => ['guest@example.org']]], JSON_THROW_ON_ERROR),
            'empty email id' => json_encode(['type' => 'email.complained', 'data' => ['email_id' => '']], JSON_THROW_ON_ERROR),
            'email id is not a string' => json_encode(['type' => 'email.sent', 'data' => ['email_id' => 7]], JSON_THROW_ON_ERROR),
        ] as $case => $body) {
            $this->deliver($body, 'msg_evt_broken_'.md5($case))->assertStatus(422)->assertJson(['status' => 'invalid_payload']);
        }

        Event::assertNotDispatched(MailDeliveryStatusChanged::class);
        $this->assertSame(0, DB::table('core_mail_events')->count());
    }

    public function test_an_unknown_event_type_stays_ignorable_whatever_its_payload_looks_like(): void
    {
        $this->deliver(json_encode(['type' => 'email.clicked', 'data' => 'anything'], JSON_THROW_ON_ERROR), 'msg_evt_unknown')->assertOk()->assertJson(['status' => 'ignored']);
    }

    public function test_the_endpoint_answers_503_while_the_secret_is_not_configured(): void
    {
        config(['services.resend.webhook_secret' => null]);

        $this->deliver($this->body('email.delivered'), 'msg_evt_nosecret')->assertStatus(503);
        $this->assertSame(0, DB::table('core_mail_events')->count());
    }

    public function test_the_secret_never_reaches_the_log(): void
    {
        $this->call('POST', $this->url(), [], [], [], $this->server('msg_evt_log', (string) now()->getTimestamp(), 'v1,bad'), $this->body('email.delivered'))->assertStatus(400);
        $this->deliver($this->body('email.delivered'), 'msg_evt_ok')->assertOk();

        $this->assertNotSame([], $this->log->getRecords());

        foreach ($this->log->getRecords() as $record) {
            $text = $record->message.json_encode($record->context);
            $this->assertStringNotContainsString(self::RAW_SECRET, $text);
            $this->assertStringNotContainsString(base64_encode(self::RAW_SECRET), $text);
        }
    }

    public function test_the_route_is_throttled_and_has_no_session_or_csrf_layer(): void
    {
        $middleware = Route::getRoutes()->getByName('mail.webhooks.resend')?->gatherMiddleware() ?? [];

        $this->assertContains('throttle:resend-webhook', $middleware);
        $this->assertNotContains('web', $middleware);
    }

    private function url(): string
    {
        return route('mail.webhooks.resend');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function body(string $type, array $data = []): string
    {
        return json_encode([
            'type' => $type,
            'created_at' => now()->toIso8601String(),
            'data' => [...['email_id' => 'email-1', 'to' => ['guest@example.org']], ...$data],
        ], JSON_THROW_ON_ERROR);
    }

    private function deliver(string $body, string $id, ?int $timestamp = null, ?string $signedBody = null): TestResponse
    {
        $timestamp ??= now()->getTimestamp();
        $key = self::RAW_SECRET;
        $signature = 'v1,'.base64_encode(hash_hmac('sha256', $id.'.'.$timestamp.'.'.($signedBody ?? $body), $key, true));

        return $this->call('POST', $this->url(), [], [], [], $this->server($id, (string) $timestamp, $signature), $body);
    }

    /**
     * @return array<string, string>
     */
    private function server(string $id, string $timestamp, string $signature): array
    {
        return [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_SVIX_ID' => $id,
            'HTTP_SVIX_TIMESTAMP' => $timestamp,
            'HTTP_SVIX_SIGNATURE' => $signature,
        ];
    }
}
