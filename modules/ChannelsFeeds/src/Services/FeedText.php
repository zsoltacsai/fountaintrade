<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Services;

final class FeedText
{
    public static function url(string $value): string
    {
        return preg_replace('/[\\p{C}\\s]/u', '', $value) ?? '';
    }

    public static function clean(string $value, int $limit): string
    {
        $clean = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', strip_tags($value)) ?? '';
        $collapsed = trim(preg_replace('/\s+/u', ' ', $clean) ?? '');

        return mb_substr($collapsed, 0, $limit);
    }
}
