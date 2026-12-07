<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

interface CookieRegistry
{
    /**
     * @return list<CookieDefinition>
     */
    public function all(): array;

    /**
     * @return list<CookieDefinition>
     */
    public function forCategory(ConsentCategory $category): array;
}
