<?php

declare(strict_types=1);

namespace App\Mail\Resend;

use Illuminate\Contracts\Bus\Dispatcher;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\LogicException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;
use Throwable;

final class ResendTransport extends AbstractTransport
{
    public function __construct(
        private readonly ResendClient $client,
        private readonly Dispatcher $bus,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    public function __toString(): string
    {
        return 'resend';
    }

    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();

        if (! $original instanceof Message) {
            throw new LogicException('Only MIME messages can be sent through Resend.');
        }

        $email = MessageConverter::toEmail($original);
        $idempotencyKey = hash('sha256', $message->getMessageId());

        try {
            $id = $this->client->send($email, $idempotencyKey);

            if ($id !== null) {
                $original->getHeaders()->addTextHeader(ResendClient::MESSAGE_ID_HEADER, $id);
            }
        } catch (ResendException $exception) {
            $this->logger->warning('Resend delivery failed, the message is queued for retry.', [
                'status' => $exception->status,
                'retryable' => $exception->retryable,
                'reason' => $exception->getMessage(),
            ]);

            $this->defer(new SendResendMessage($email, $idempotencyKey));
        }
    }

    private function defer(SendResendMessage $job): void
    {
        try {
            $this->bus->dispatch($job);
        } catch (Throwable $exception) {
            $this->logger->error('Resend delivery could not be queued, the message is lost.', [
                'exception' => $exception::class,
                'reason' => $exception->getMessage(),
            ]);
        }
    }
}
