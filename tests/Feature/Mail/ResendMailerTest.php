<?php

declare(strict_types=1);

namespace Tests\Feature\Mail;

use App\Mail\Resend\ResendClient;
use App\Mail\Resend\ResendException;
use App\Mail\Resend\SendResendMessage;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Mockery;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

final class ResendMailerTest extends TestCase
{
    private const string KEY = 're_test_key_sentinel_0123456789';

    private TestHandler $log;

    protected function setUp(): void
    {
        parent::setUp();

        $this->log = new TestHandler;
        $this->app->instance(LoggerInterface::class, new Logger('test', [$this->log]));

        config([
            'mail.default' => 'resend',
            'mail.from.address' => 'noreply@vendolum.com',
            'mail.from.name' => 'Vendolum',
            'services.resend.key' => self::KEY,
            'services.resend.base_url' => 'https://api.resend.com',
        ]);
        $this->app->make(MailManager::class)->purge('resend');

        Queue::fake();
    }

    public function test_a_message_is_posted_to_the_resend_api_with_the_key_and_an_idempotency_key(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'msg_1'], 200)]);

        $this->send();

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://api.resend.com/emails'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer '.self::KEY)
                && $request->hasHeader('Idempotency-Key')
                && $request['from'] === 'Vendolum <noreply@vendolum.com>'
                && $request['to'] === ['guest@example.org']
                && $request['subject'] === 'Welcome'
                && str_contains($request['html'], '<p>Hello</p>');
        });
        Queue::assertNothingPushed();
        $this->assertSame([], $this->log->getRecords());
    }

    public function test_cc_bcc_reply_to_and_attachments_are_forwarded(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'msg_1'], 200)]);

        Mail::to('guest@example.org')
            ->cc('copy@example.org')
            ->bcc('hidden@example.org')
            ->send($this->mailable()->replyTo('support@vendolum.com')->attachData('PDF-BYTES', 'receipt.pdf', ['mime' => 'application/pdf']));

        Http::assertSent(function (Request $request): bool {
            $attachment = $request['attachments'][0] ?? [];

            return $request['cc'] === ['copy@example.org']
                && $request['bcc'] === ['hidden@example.org']
                && $request['reply_to'] === ['support@vendolum.com']
                && ($attachment['filename'] ?? null) === 'receipt.pdf'
                && ($attachment['content'] ?? null) === base64_encode('PDF-BYTES')
                && ($attachment['content_type'] ?? null) === 'application/pdf';
        });
    }

    /**
     * @return array<string, array{int, bool}>
     */
    public static function rejections(): array
    {
        return [
            'validation error' => [422, false],
            'unauthorized key' => [401, false],
            'forbidden domain' => [403, false],
            'rate limited' => [429, true],
            'server error' => [500, true],
            'bad gateway' => [502, true],
            'service unavailable' => [503, true],
        ];
    }

    #[DataProvider('rejections')]
    public function test_a_provider_error_does_not_break_the_request_and_the_message_is_queued(int $status, bool $retryable): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['statusCode' => $status, 'name' => 'provider_error', 'message' => 'The provider said no.'], $status)]);

        $this->send();

        Queue::assertPushed(SendResendMessage::class, 1);
        $record = $this->log->getRecords()[0];
        $this->assertSame('warning', strtolower($record->level->getName()));
        $this->assertSame($status, $record->context['status']);
        $this->assertSame($retryable, $record->context['retryable']);
        $this->assertStringContainsString('The provider said no.', $record->context['reason']);
    }

    public function test_a_timeout_does_not_break_the_request_and_the_message_is_queued(): void
    {
        Http::fake(fn (): never => throw new ConnectionException('cURL error 28: Operation timed out after 10001 milliseconds'));

        $this->send();

        Queue::assertPushed(SendResendMessage::class, 1);
        $this->assertTrue($this->log->getRecords()[0]->context['retryable']);
        $this->assertStringContainsString('timed out', $this->log->getRecords()[0]->context['reason']);
    }

    public function test_the_http_client_is_given_the_configured_timeouts(): void
    {
        config(['services.resend.timeout' => 7, 'services.resend.connect_timeout' => 3]);
        Http::fake(['api.resend.com/*' => Http::response([], 200)]);

        $this->send();

        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Idempotency-Key'));
        $client = $this->app->make(ResendClient::class);
        $timeouts = (fn (): array => [$this->timeout, $this->connectTimeout])->call($client);
        $this->assertSame([7, 3], $timeouts);
    }

    public function test_a_missing_key_calls_nothing_and_queues_the_message_for_a_permanent_failure(): void
    {
        config(['services.resend.key' => null]);
        Http::fake();

        $this->send();

        Http::assertNothingSent();
        Queue::assertPushed(SendResendMessage::class, 1);
        $this->assertFalse($this->log->getRecords()[0]->context['retryable']);
        $this->assertStringContainsString('RESEND_API_KEY is not configured', $this->log->getRecords()[0]->context['reason']);
    }

    public function test_the_key_never_reaches_the_log_even_when_the_provider_echoes_it(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['name' => 'invalid_api_key', 'message' => 'API key '.self::KEY.' is invalid'], 401)]);

        $this->send();

        $logged = json_encode(array_map(fn ($record): array => [$record->message, $record->context], $this->log->getRecords()), JSON_THROW_ON_ERROR);
        $this->assertNotEmpty($this->log->getRecords());
        $this->assertStringNotContainsString(self::KEY, $logged);
        $this->assertStringContainsString('[REDACTED]', $logged);
    }

    public function test_the_queued_message_reuses_the_idempotency_key_of_the_first_attempt(): void
    {
        Http::fake(['api.resend.com/*' => Http::response([], 503)]);

        $this->send();

        $sent = null;
        Http::assertSent(function (Request $request) use (&$sent): bool {
            $sent = $request->header('Idempotency-Key')[0];

            return true;
        });
        Queue::assertPushed(SendResendMessage::class, fn (SendResendMessage $job): bool => $job->idempotencyKey === $sent && $job->queue === 'mail');
    }

    public function test_a_queue_failure_while_deferring_is_logged_and_does_not_break_the_request(): void
    {
        Http::fake(['api.resend.com/*' => Http::response([], 500)]);
        $this->app->instance(Dispatcher::class, Mockery::mock(Dispatcher::class)->shouldReceive('dispatch')->andThrow(new RuntimeException('Redis is down'))->getMock());
        $this->app->make(MailManager::class)->purge('resend');

        $this->send();

        $messages = array_map(fn ($record): string => $record->message, $this->log->getRecords());
        $this->assertContains('Resend delivery could not be queued, the message is lost.', $messages);
    }

    public function test_the_retry_job_delivers_the_message(): void
    {
        Http::fake(['api.resend.com/*' => Http::sequence()->push([], 500)->push(['id' => 'msg_2'], 200)]);
        $this->send();
        $job = $this->queuedJob();

        $this->app->call($job->handle(...));

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Idempotency-Key', $job->idempotencyKey));
    }

    public function test_the_retry_job_throws_on_a_retryable_failure_so_the_queue_backs_off(): void
    {
        Http::fake(['api.resend.com/*' => Http::response([], 500)]);
        $this->send();
        $job = $this->queuedJob();

        $this->expectException(ResendException::class);

        $this->app->call($job->handle(...));
    }

    public function test_the_retry_job_fails_at_once_on_a_permanent_failure(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['name' => 'validation_error', 'message' => 'Invalid from'], 422)]);
        $this->send();
        $job = $this->queuedJob();
        $queueJob = Mockery::mock(QueueJob::class);
        $queueJob->shouldReceive('attempts')->andReturn(1);
        $queueJob->shouldReceive('fail')->once()->with(Mockery::type(ResendException::class));
        $job->setJob($queueJob);

        $this->app->call($job->handle(...));
    }

    public function test_the_retry_job_has_a_bounded_backoff_on_the_mail_queue(): void
    {
        Http::fake(['api.resend.com/*' => Http::response([], 500)]);
        $this->send();
        $job = $this->queuedJob();

        $this->assertSame('mail', $job->queue);
        $this->assertSame(6, $job->tries);
        $this->assertSame([30, 120, 600, 1800, 3600], $job->backoff);
        $this->assertSame(60, $job->timeout);
        $this->assertTrue($job->afterCommit);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function displayNames(): array
    {
        return [
            'plain words' => ['Vendolum', 'Vendolum <noreply@vendolum.com>'],
            'words with a space' => ['Vendolum Support', 'Vendolum Support <noreply@vendolum.com>'],
            'accented letters' => ['Árvíztűrő Kft', 'Árvíztűrő Kft <noreply@vendolum.com>'],
            'digits' => ['Shop 24', 'Shop 24 <noreply@vendolum.com>'],
            'comma' => ['Vendolum, Inc.', '"Vendolum, Inc." <noreply@vendolum.com>'],
            'angle brackets' => ['Vendolum <Support>', '"Vendolum <Support>" <noreply@vendolum.com>'],
            'quote and backslash' => ['A "B" \\ C', '"A \\"B\\" \\\\ C" <noreply@vendolum.com>'],
            'no name' => ['', 'noreply@vendolum.com'],
        ];
    }

    #[DataProvider('displayNames')]
    public function test_the_sender_name_is_quoted_only_when_it_is_not_plain_words(string $name, string $expected): void
    {
        $email = (new Email)->from(new Address('noreply@vendolum.com', $name))->to('guest@example.org')->subject('Hello')->text('Hi');

        $this->assertSame($expected, $this->app->make(ResendClient::class)->payload($email)['from']);
    }

    public function test_line_breaks_cannot_inject_headers_through_the_subject_the_names_or_the_headers(): void
    {
        $email = (new Email)
            ->from(new Address('noreply@vendolum.com', "Vendolum\r\nBcc: evil@example.org"))
            ->to(new Address('guest@example.org', "Guest\nBcc: evil@example.org"))
            ->subject("Welcome\r\nBcc: evil@example.org")
            ->text('Hi');
        $email->getHeaders()->addTextHeader('X-Custom', "one\r\nBcc: evil@example.org");

        $payload = $this->app->make(ResendClient::class)->payload($email);

        $this->assertSame('Welcome Bcc: evil@example.org', $payload['subject']);
        $this->assertArrayNotHasKey('bcc', $payload);
        $this->assertSame('one Bcc: evil@example.org', $payload['headers']['X-Custom']);
        $this->assertSame(0, preg_match('/[\r\n]/', $payload['from'].$payload['to'][0].$payload['subject'].$payload['headers']['X-Custom']));
    }

    public function test_an_address_with_a_line_break_is_refused_before_anything_is_sent(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Address("guest@example.org\r\nBcc: evil@example.org");
    }

    public function test_the_queued_message_survives_serialization_with_its_attachment(): void
    {
        Http::fake(['api.resend.com/*' => Http::response([], 503)]);
        Mail::to('guest@example.org')->send($this->mailable()->attachData('PDF-BYTES', 'receipt.pdf', ['mime' => 'application/pdf']));
        $job = $this->queuedJob();
        $client = $this->app->make(ResendClient::class);

        $copy = unserialize(serialize($job));

        $this->assertInstanceOf(SendResendMessage::class, $copy);
        $this->assertSame($job->idempotencyKey, $copy->idempotencyKey);
        $this->assertSame('mail', $copy->queue);
        $this->assertSame($client->payload($job->email), $client->payload($copy->email));
        $this->assertSame(base64_encode('PDF-BYTES'), $client->payload($copy->email)['attachments'][0]['content']);
    }

    private function send(): void
    {
        Mail::to('guest@example.org')->send($this->mailable());
    }

    private function queuedJob(): SendResendMessage
    {
        $jobs = Queue::pushed(SendResendMessage::class);
        $this->assertCount(1, $jobs);

        return $jobs->first();
    }

    private function mailable(): Mailable
    {
        return new class extends Mailable
        {
            public function envelope(): Envelope
            {
                return new Envelope(subject: 'Welcome');
            }

            public function content(): Content
            {
                return new Content(htmlString: '<p>Hello</p>');
            }

            /**
             * @return list<Attachment>
             */
            public function attachments(): array
            {
                return [];
            }
        };
    }
}
