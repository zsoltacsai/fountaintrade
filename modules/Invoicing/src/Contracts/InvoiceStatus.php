<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

enum InvoiceStatus: string
{
    case Draft = 'draft';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('invoicing::invoicing.statuses.draft'),
        };
    }
}
