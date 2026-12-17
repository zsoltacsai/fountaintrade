<?php

declare(strict_types=1);

namespace App\Mail\Resend;

use RuntimeException;

final class InvalidWebhookSignature extends RuntimeException
{
    private function __construct(public readonly string $reason)
    {
        parent::__construct('The webhook signature is invalid.');
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
