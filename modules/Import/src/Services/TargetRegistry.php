<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use FountainTrade\Core\Contracts\Import\ImportTarget;
use Illuminate\Contracts\Container\Container;
use LogicException;

final class TargetRegistry
{
    public function __construct(private readonly Container $container) {}

    /**
     * @return array<string, ImportTarget>
     */
    public function all(): array
    {
        $targets = [];

        foreach ($this->container->tagged(ImportTarget::TAG) as $target) {
            if (! $target instanceof ImportTarget) {
                continue;
            }

            if (isset($targets[$target->key()])) {
                throw new LogicException('Duplicate import target key ['.$target->key().'].');
            }

            $targets[$target->key()] = $target;
        }

        return $targets;
    }

    public function find(string $key): ?ImportTarget
    {
        return $this->all()[$key] ?? null;
    }
}
