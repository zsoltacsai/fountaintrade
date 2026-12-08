<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

final readonly class PersonalDataExport
{
    /**
     * @param  list<array<string, scalar|null>>  $records
     */
    public function __construct(
        public string $source,
        public array $records,
        public ?string $note = null,
    ) {}
}
