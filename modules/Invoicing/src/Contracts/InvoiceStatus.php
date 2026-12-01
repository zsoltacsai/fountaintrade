<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Uncertain = 'uncertain';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('invoicing::invoicing.statuses.draft'),
            self::Issued => __('invoicing::invoicing.statuses.issued'),
            self::Uncertain => __('invoicing::invoicing.statuses.uncertain'),
        };
    }
}
