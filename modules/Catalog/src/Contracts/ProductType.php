<?php

declare(strict_types=1);

namespace FountainTrade\Catalog\Contracts;

enum ProductType: string
{
    case RawMaterial = 'raw_material';
    case SemiFinished = 'semi_finished';
    case FinishedGood = 'finished_good';

    public function label(): string
    {
        return match ($this) {
            self::RawMaterial => __('catalog::products.types.raw_material'),
            self::SemiFinished => __('catalog::products.types.semi_finished'),
            self::FinishedGood => __('catalog::products.types.finished_good'),
        };
    }
}
