<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tenancy;

use Closure;
use Illuminate\Queue\Queue;

final class TenantQueuePayloadHook extends Queue
{
    private static ?Closure $callback = null;

    public static function register(): void
    {
        self::$callback ??= static fn (?string $connection, ?string $queue, array $payload): array => app(TenantQueuePropagator::class)->payload($connection, $queue, $payload);

        if (in_array(self::$callback, self::$createPayloadCallbacks, true)) {
            return;
        }

        Queue::createPayloadUsing(self::$callback);
    }
}
