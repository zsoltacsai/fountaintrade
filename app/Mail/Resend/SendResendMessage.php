<?php

declare(strict_types=1);

namespace App\Mail\Resend;

use FountainTrade\Core\Contracts\Queue\QueueName;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Component\Mime\Email;
use Throwable;

final class SendResendMessage implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 6;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800, 3600];

    public function __construct(
        public readonly Email $email,
        #[SensitiveParameter] public readonly string $idempotencyKey,
    ) {
        $this->onQueue(QueueName::Mail->value);
        $this->afterCommit();
    }

    public function handle(ResendClient $client, LoggerInterface $logger): void
    {
        try {
            $client->send($this->email, $this->idempotencyKey);
        } catch (ResendException $exception) {
            $logger->warning('Resend delivery attempt failed.', [
                'attempt' => $this->attempts(),
                'status' => $exception->status,
                'retryable' => $exception->retryable,
                'reason' => $exception->getMessage(),
            ]);

            if (! $exception->retryable) {
                $this->fail($exception);

                return;
            }

            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        app(LoggerInterface::class)->error('Resend delivery abandoned.', [
            'attempts' => $this->attempts(),
            'reason' => $exception->getMessage(),
        ]);
    }
}
