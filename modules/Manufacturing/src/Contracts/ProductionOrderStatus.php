<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

enum ProductionOrderStatus: string
{
    case Planned = 'planned';
    case Released = 'released';
    case InProgress = 'in_progress';
    case PartiallyCompleted = 'partially_completed';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => __('manufacturing::orders.statuses.planned'),
            self::Released => __('manufacturing::orders.statuses.released'),
            self::InProgress => __('manufacturing::orders.statuses.in_progress'),
            self::PartiallyCompleted => __('manufacturing::orders.statuses.partially_completed'),
            self::Closed => __('manufacturing::orders.statuses.closed'),
            self::Cancelled => __('manufacturing::orders.statuses.cancelled'),
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, self::openStatuses(), true);
    }

    /**
     * @return list<self>
     */
    public static function openStatuses(): array
    {
        return [self::Released, self::InProgress, self::PartiallyCompleted];
    }
}
