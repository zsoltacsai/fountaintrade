<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

final readonly class PersonalDataSubject
{
    public function __construct(
        public string $type,
        public int $id,
        public int $tenantId,
    ) {}
}
