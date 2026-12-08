<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Offline;

enum ConflictReason: string
{
    case OfflineWindowExceeded = 'offline_window_exceeded';
    case ClockInFuture = 'clock_in_future';
    case ClockInPast = 'clock_in_past';
    case ClosedDay = 'closed_day';
    case InvalidLocation = 'invalid_location';
    case UnknownVatRate = 'unknown_vat_rate';
    case ReceiptNumberConflict = 'receipt_number_conflict';
    case TokenCollision = 'token_collision';
    case InvalidSale = 'invalid_sale';
    case UnknownSale = 'unknown_sale';
    case InvalidReturn = 'invalid_return';

    public function acceptable(): bool
    {
        return in_array($this, [
            self::OfflineWindowExceeded,
            self::ClockInFuture,
            self::ClockInPast,
            self::ClosedDay,
            self::UnknownSale,
        ], true);
    }
}
