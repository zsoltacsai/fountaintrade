<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Contracts;

interface MaterialRequirements
{
    /**
     * @return list<MaterialShortageLine>
     */
    public function shortages(bool $expandToRawMaterials = false): array;
}
