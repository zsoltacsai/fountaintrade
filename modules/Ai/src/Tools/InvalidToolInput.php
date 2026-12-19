<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Tools;

use RuntimeException;

final class InvalidToolInput extends RuntimeException
{
    /**
     * @param  list<string>  $fields
     */
    private function __construct(public readonly array $fields)
    {
        parent::__construct('The tool input is invalid.');
    }

    /**
     * @param  list<string>  $fields
     */
    public static function fields(array $fields): self
    {
        return new self($fields);
    }
}
