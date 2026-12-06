<?php

declare(strict_types=1);

namespace FountainTrade\Import\Profiles;

final readonly class ProfileColumn
{
    /**
     * @param  list<string>  $headers
     */
    public function __construct(
        public string $id,
        public array $headers,
        public bool $required,
    ) {}
}
