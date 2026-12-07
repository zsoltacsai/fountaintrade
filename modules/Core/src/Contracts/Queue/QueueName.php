<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Queue;

enum QueueName: string
{
    case Critical = 'critical';
    case Default = 'default';
    case Invoicing = 'invoicing';
    case Channels = 'channels';
    case Feeds = 'feeds';
    case Ai = 'ai';
    case Mail = 'mail';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $name): string => $name->value, self::cases());
    }
}
