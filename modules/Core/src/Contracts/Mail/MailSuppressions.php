<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Mail;

use SensitiveParameter;

interface MailSuppressions
{
    public function isSuppressed(#[SensitiveParameter] string $address): bool;

    public function addressHash(#[SensitiveParameter] string $address): string;
}
