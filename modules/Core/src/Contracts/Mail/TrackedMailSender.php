<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Mail;

use Illuminate\Mail\Mailable;
use InvalidArgumentException;

interface TrackedMailSender
{
    public const string REFERENCE_PATTERN = '/^[A-Za-z0-9_-]{1,128}$/';

    /**
     * @throws InvalidArgumentException when the reference is not made of letters, digits, underscores and dashes (1 to 128 characters)
     */
    public function send(Mailable $mailable, string $reference): TrackedMailReceipt;
}
