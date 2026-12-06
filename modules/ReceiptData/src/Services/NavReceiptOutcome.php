<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

final readonly class NavReceiptOutcome
{
    private function __construct(
        public NavOutcomeKind $kind,
        public ?string $receiptId,
        public ?string $code,
    ) {}

    public static function accepted(string $receiptId): self
    {
        return new self(NavOutcomeKind::Accepted, $receiptId, null);
    }

    public static function rejected(string $code): self
    {
        return new self(NavOutcomeKind::Rejected, null, $code);
    }

    public static function transient(string $code): self
    {
        return new self(NavOutcomeKind::Transient, null, $code);
    }

    public static function unknown(string $code): self
    {
        return new self(NavOutcomeKind::Unknown, null, $code);
    }

    public static function found(string $receiptId): self
    {
        return new self(NavOutcomeKind::Found, $receiptId, null);
    }

    public static function conflict(): self
    {
        return new self(NavOutcomeKind::Conflict, null, 'conflicting_receipt');
    }

    public static function notFound(): self
    {
        return new self(NavOutcomeKind::NotFound, null, null);
    }
}
