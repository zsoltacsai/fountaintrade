<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

use Closure;
use LogicException;

final class ActiveCall
{
    private ?Principal $principal = null;

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public function during(Principal $principal, Closure $callback): mixed
    {
        $previous = $this->principal;
        $this->principal = $principal;

        try {
            return $callback();
        } finally {
            $this->principal = $previous;
        }
    }

    public function principal(): Principal
    {
        return $this->principal ?? throw new LogicException('No tool call is running.');
    }
}
