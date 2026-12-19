<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds;

use RuntimeException;

final class InvalidFeedOperation extends RuntimeException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    public function reason(): string
    {
        return $this->getMessage();
    }
}
