<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Proposals;

use RuntimeException;

final class InvalidProposal extends RuntimeException
{
    /**
     * @param  list<string>  $fields
     */
    public function __construct(public readonly array $fields)
    {
        parent::__construct('The proposal parameters are not valid.');
    }
}
