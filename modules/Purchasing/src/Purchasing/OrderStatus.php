<?php

declare(strict_types=1);

namespace FountainTrade\Purchasing\Purchasing;

enum OrderStatus: string
{
    case Draft = 'draft';
    case Ordered = 'ordered';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Cancelled = 'cancelled';
    case ClosedShort = 'closed_short';

    /**
     * @return list<self>
     */
    public function next(): array
    {
        return match ($this) {
            self::Draft => [self::Ordered, self::Cancelled],
            self::Ordered => [self::PartiallyReceived, self::Received, self::Cancelled],
            self::PartiallyReceived => [self::Received, self::ClosedShort],
            self::Received, self::Cancelled, self::ClosedShort => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->next(), true);
    }

    public function canReceive(): bool
    {
        return $this === self::Ordered || $this === self::PartiallyReceived;
    }

    public function isEditable(): bool
    {
        return $this === self::Draft;
    }

    public function isFinal(): bool
    {
        return $this->next() === [];
    }
}
