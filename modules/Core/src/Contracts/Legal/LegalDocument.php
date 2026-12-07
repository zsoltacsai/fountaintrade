<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Legal;

final readonly class LegalDocument
{
    /**
     * @param  list<array{id: string, title: string}>  $sections
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $html,
        public string $version,
        public string $updatedAt,
        public bool $reviewed,
        public bool $translated,
        public array $sections,
        public string $markdown = '',
        public string $hash = '',
    ) {}
}
