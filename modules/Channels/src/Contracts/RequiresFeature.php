<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

interface RequiresFeature
{
    public function featureFlag(): ?string;
}
