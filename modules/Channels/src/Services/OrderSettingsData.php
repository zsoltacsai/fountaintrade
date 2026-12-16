<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Models\Connection;

final readonly class OrderSettingsData
{
    public const array IMPORTABLE_STATUSES = ['pending', 'on-hold', 'processing', 'completed'];

    public const array DEFAULT_STATUSES = ['processing', 'completed'];

    public const array CANCELLING_STATUSES = ['cancelled', 'failed', 'trash', 'refunded'];

    public const int DEFAULT_POLL_MINUTES = 5;

    public const int MAX_POLL_MINUTES = 60;

    /**
     * @param  list<string>  $importStatuses
     */
    public function __construct(public array $importStatuses, public int $pollMinutes) {}

    public static function of(Connection $connection): self
    {
        $orders = is_array($connection->settings['orders'] ?? null) ? $connection->settings['orders'] : [];
        $statuses = is_array($orders['import_statuses'] ?? null) ? array_values(array_intersect(self::IMPORTABLE_STATUSES, array_map('strval', $orders['import_statuses']))) : self::DEFAULT_STATUSES;
        $minutes = is_numeric($orders['poll_minutes'] ?? null) ? (int) $orders['poll_minutes'] : self::DEFAULT_POLL_MINUTES;

        return new self($statuses === [] ? self::DEFAULT_STATUSES : $statuses, max(1, min($minutes, self::MAX_POLL_MINUTES)));
    }
}
