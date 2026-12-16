<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

use RuntimeException;

final class InvalidDailyClosing extends RuntimeException
{
    private function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    public static function unknownTenant(): self
    {
        return new self('unknown_tenant');
    }

    public static function unknownLocation(): self
    {
        return new self('unknown_location');
    }

    public static function alreadyClosed(): self
    {
        return new self('already_closed');
    }

    public static function windowOverlapsExisting(): self
    {
        return new self('window_overlaps_existing');
    }

    public static function dayNotFinished(): self
    {
        return new self('day_not_finished');
    }

    public static function amountOutOfRange(): self
    {
        return new self('amount_out_of_range');
    }

    public static function closingInProgress(): self
    {
        return new self('closing_in_progress');
    }
}
