<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

final readonly class PersonalDataAccess
{
    /**
     * @param  list<string>  $fields
     */
    public function __construct(
        public PersonalDataAccessKind $kind,
        public string $subjectType,
        public int|string|null $subjectId,
        public int $count,
        public string $purpose,
        public array $fields = [],
        public bool $filtered = false,
        public ?int $tenantId = null,
        public ?int $actorId = null,
    ) {}
}
