<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

enum BomFulfilment: string
{
    case MakeToStock = 'make_to_stock';
    case AssembleOnSale = 'assemble_on_sale';

    public function label(): string
    {
        return match ($this) {
            self::MakeToStock => __('manufacturing::boms.fulfilments.make_to_stock'),
            self::AssembleOnSale => __('manufacturing::boms.fulfilments.assemble_on_sale'),
        };
    }
}
