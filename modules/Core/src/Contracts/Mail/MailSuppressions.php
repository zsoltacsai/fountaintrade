<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Mail;

use SensitiveParameter;

interface MailSuppressions
{
    public function isSuppressed(#[SensitiveParameter] string $address): bool;

    /**
     * Keyed (HMAC-SHA256) digest of the normalized address, bound to a server-side secret derived from the application key.
     */
    public function addressHash(#[SensitiveParameter] string $address): string;
}
