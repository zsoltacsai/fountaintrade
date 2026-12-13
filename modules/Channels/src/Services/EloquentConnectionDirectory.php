<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\ConnectionDirectory;
use FountainTrade\Channels\Contracts\ConnectionSummary;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;

final readonly class EloquentConnectionDirectory implements ConnectionDirectory
{
    public function __construct(private Connections $connections) {}

    public function all(): array
    {
        return array_values($this->connections->all()
            ->map(static fn ($connection): ConnectionSummary => $connection->toSummary())
            ->all());
    }

    public function find(int $id): ?ConnectionSummary
    {
        try {
            return $this->connections->get($id)->toSummary();
        } catch (InvalidChannelOperation $operation) {
            if ($operation->reason === 'connection_not_found') {
                return null;
            }

            throw $operation;
        }
    }
}
