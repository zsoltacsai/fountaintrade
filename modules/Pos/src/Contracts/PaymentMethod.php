<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Contracts;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Card = 'card';

    public function label(): string
    {
        return match ($this) {
            self::Cash => __('pos::pos.payment_methods.cash'),
            self::Card => __('pos::pos.payment_methods.card'),
        };
    }
}
