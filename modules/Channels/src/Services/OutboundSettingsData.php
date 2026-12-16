<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Models\Connection;

final readonly class OutboundSettingsData
{
    public const string FIXED = 'fixed';

    public const string PERCENT = 'percent';

    public const int DEFAULT_DELAY = 30;

    public const int MAX_DELAY = 600;

    public const int DEFAULT_RATE_LIMIT = 60;

    public const int MIN_RATE_LIMIT = 10;

    public const int MAX_RATE_LIMIT = 300;

    public const int MAX_LOCATIONS = 50;

    public const string MAX_FIXED_RESERVE = '1000000';

    public const string SOURCE_VENDOLUM = 'vendolum';

    public const string SOURCE_STORE = 'store';

    /**
     * @param  list<int>  $locationIds
     */
    public function __construct(
        public array $locationIds,
        public string $reserveMode,
        public string $reserve,
        public int $delaySeconds,
        public int $rateLimitPerMinute,
        public bool $priceSync = false,
        public string $priceSource = self::SOURCE_VENDOLUM,
    ) {}

    /**
     * @param  list<int>  $locationIds
     */
    public static function of(Connection $connection, array $locationIds): self
    {
        $stored = $connection->settings['outbound'] ?? [];
        $stored = is_array($stored) ? $stored : [];

        $mode = $stored['reserve_mode'] ?? self::FIXED;
        $reserve = $stored['reserve'] ?? '0';
        $delay = $stored['delay'] ?? self::DEFAULT_DELAY;
        $rate = $stored['rate_limit'] ?? self::DEFAULT_RATE_LIMIT;

        return new self(
            $locationIds,
            $mode === self::PERCENT ? self::PERCENT : self::FIXED,
            is_string($reserve) && is_numeric($reserve) ? $reserve : '0',
            is_int($delay) ? max(0, min(self::MAX_DELAY, $delay)) : self::DEFAULT_DELAY,
            is_int($rate) ? max(self::MIN_RATE_LIMIT, min(self::MAX_RATE_LIMIT, $rate)) : self::DEFAULT_RATE_LIMIT,
            ($stored['price_sync'] ?? false) === true,
            ($stored['price_source'] ?? null) === self::SOURCE_STORE ? self::SOURCE_STORE : self::SOURCE_VENDOLUM,
        );
    }
}
