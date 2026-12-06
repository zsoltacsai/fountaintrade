<?php

declare(strict_types=1);

namespace FountainTrade\Import\Reading;

use Generator;

interface TabularFile
{
    /**
     * @return Generator<int, SourceRow>
     */
    public function read(string $encoding, string $delimiter): Generator;

    public function close(): void;
}
