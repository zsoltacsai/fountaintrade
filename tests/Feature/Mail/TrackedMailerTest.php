<?php

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Mail\Resend\SendResendMessage;
use FountainTrade\Core\Contracts\Mail\MailTracking;
use FountainTrade\Core\Contracts\Mail\TrackedMailSender;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tests\TestCase;

final class TrackedMailerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(LoggerInterface::class, new NullLogger);
        config([
            'mail.default' => 'resend',
            'mail.from.address' => 'noreply@vendolum.com',
            'mail.from.name' => 'Vendolum',
            'services.resend.key' => 're_test_key_sentinel_0123456789',
            'services.resend.base_url' => 'https://api.resend.com',
        ]);
        $this->app->make(MailManager::class)->purge('resend');
        Queue::fake();
    }

    public function test_a_resend_message_returns_the_provider_id_and_carries_the_reference_as_a_tag(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'msg_tracked_1'], 200)]);

        $receipt = $this->sender()->send($this->mailable(), 'delivery-42');

        $this->assertSame(MailTracking::Tracked, $receipt->tracking);
        $this->assertSame('msg_tracked_1', $receipt->providerMessageId);
        Http::assertSent(fn (Request $request): bool => $request['tags'] === [['name' => 'reference', 'value' => 'delivery-42']]
            && ! array_key_exists('headers', $request->data()));
    }

    public function test_a_failed_first_attempt_is_deferred_and_still_carries_the_reference(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['name' => 'internal_server_error', 'message' => 'later'], 500)]);

        $receipt = $this->sender()->send($this->mailable(), 'delivery-43');

        $this->assertSame(MailTracking::Deferred, $receipt->tracking);
        $this->assertNull($receipt->providerMessageId);
        Queue::assertPushed(SendResendMessage::class, fn (SendResendMessage $job): bool => $job->email->getHeaders()->get('X-Vendolum-Reference')?->getBodyAsString() === 'delivery-43');
    }

    public function test_another_mailer_reports_that_there_is_no_status_tracking(): void
    {
        config(['mail.default' => 'array']);
        Http::fake();
        Mail::fake();

        $receipt = $this->sender()->send($this->mailable(), 'delivery-44');

        $this->assertSame(MailTracking::Untracked, $receipt->tracking);
        $this->assertNull($receipt->providerMessageId);
        Http::assertNothingSent();
        Mail::assertSentCount(1);
    }

    public function test_an_invalid_reference_is_refused_before_anything_is_sent(): void
    {
        Http::fake();

        foreach (['', 'has space', 'tag;drop', str_repeat('a', 129)] as $reference) {
            try {
                $this->sender()->send($this->mailable(), $reference);
                $this->fail('The reference must be refused.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        Http::assertNothingSent();
    }

    private function sender(): TrackedMailSender
    {
        return $this->app->make(TrackedMailSender::class);
    }

    private function mailable(): Mailable
    {
        return (new class extends Mailable
        {
            public function envelope(): Envelope
            {
                return new Envelope(subject: 'Invoice');
            }

            public function content(): Content
            {
                return new Content(htmlString: '<p>Hello</p>');
            }
        })->to('guest@example.org');
    }
}
