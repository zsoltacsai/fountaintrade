<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

enum BomStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('manufacturing::boms.statuses.draft'),
            self::Active => __('manufacturing::boms.statuses.active'),
            self::Archived => __('manufacturing::boms.statuses.archived'),
        };
    }
}
