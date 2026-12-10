<?php

declare(strict_types=1);

namespace App\Mail\Resend;

use Symfony\Component\Mailer\Exception\TransportException;
use Throwable;

final class ResendException extends TransportException
{
    private function __construct(string $message, public readonly bool $retryable, public readonly ?int $status = null, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function notConfigured(): self
    {
        return new self('RESEND_API_KEY is not configured.', false);
    }

    public static function unreachable(string $reason, ?Throwable $previous = null): self
    {
        return new self('Resend could not be reached: '.$reason, true, null, $previous);
    }

    public static function rejected(int $status, ?string $name, ?string $detail): self
    {
        $message = 'Resend rejected the message with HTTP '.$status;

        if ($name !== null && $name !== '') {
            $message .= ' ('.$name.')';
        }

        if ($detail !== null && $detail !== '') {
            $message .= ': '.$detail;
        }

        return new self($message, self::isRetryable($status), $status);
    }

    private static function isRetryable(int $status): bool
    {
        return $status === 408 || $status === 409 || $status === 429 || $status >= 500;
    }
}
