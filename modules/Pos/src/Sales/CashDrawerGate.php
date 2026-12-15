<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Sales;

use FountainTrade\Cash\Contracts\CashBook;

final readonly class CashDrawerGate
{
    public function __construct(private CashBook $cash) {}

    public function hasRegister(int $locationId): bool
    {
        foreach ($this->cash->registers() as $register) {
            if ($register->locationId === $locationId && $register->active) {
                return true;
            }
        }

        return false;
    }

    public function isOpen(int $locationId): bool
    {
        foreach ($this->cash->registers() as $register) {
            if ($register->locationId === $locationId && $register->active && $this->cash->current($register->id) !== null) {
                return true;
            }
        }

        return false;
    }
}
