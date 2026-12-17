<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Mail;

final readonly class TrackedMailReceipt
{
    public function __construct(
        public MailTracking $tracking,
        public ?string $providerMessageId,
    ) {}

    public static function tracked(string $providerMessageId): self
    {
        return new self(MailTracking::Tracked, $providerMessageId);
    }

    public static function deferred(): self
    {
        return new self(MailTracking::Deferred, null);
    }

    public static function untracked(): self
    {
        return new self(MailTracking::Untracked, null);
    }
}
