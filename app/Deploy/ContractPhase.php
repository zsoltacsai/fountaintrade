<?php

declare(strict_types=1);

namespace App\Deploy;

use Closure;

final class ContractPhase
{
    private bool $active = false;

    public function isActive(): bool
    {
        return $this->active;
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public function run(Closure $callback): mixed
    {
        $wasActive = $this->active;
        $this->active = true;

        try {
            return $callback();
        } finally {
            $this->active = $wasActive;
        }
    }
}
