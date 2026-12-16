<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Carbon\CarbonImmutable;
use FountainTrade\Channels\Contracts\ConnectionStatus;
use FountainTrade\Channels\Contracts\ConnectorFailure;
use FountainTrade\Channels\Contracts\ConnectorFailureReason;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Models\Connection;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Facades\DB;

final readonly class OrderPoller
{
    public const string STREAM = 'orders';

    public const int OVERLAP_SECONDS = 300;

    public const int MAX_PAGES = 20;

    public const int PAGE_SIZE = 100;

    public function __construct(
        private ChannelsGate $gate,
        private ConnectorSessions $sessions,
        private OrderIngest $ingest,
        private Repository $config,
    ) {}

    /**
     * @throws ConnectorFailure
     * @throws InvalidChannelOperation
     */
    public function run(int $connectionId): int
    {
        $this->gate->assert(OrderIngest::FLAG);

        $connection = Connection::query()->find($connectionId) ?? throw InvalidChannelOperation::because('connection_not_found');
        if ($connection->throttled_until !== null && $connection->throttled_until->isAfter(now())) {
            return 0;
        }

        $session = $this->sessions->open($connection->id, [ConnectionStatus::Active, ConnectionStatus::Degraded]);
        $cursor = $this->cursor($connection);
        $since = $cursor->subSeconds(self::OVERLAP_SECONDS);
        $newest = $cursor;
        $processed = 0;
        $pageCursor = null;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $startedAt = now()->toImmutable();
            try {
                $result = $session->connector->listOrdersModifiedSince($session->access, $since, $pageCursor, self::PAGE_SIZE);
            } catch (ConnectorFailure $failure) {
                if ($failure->reason !== ConnectorFailureReason::RateLimited) {
                    throw $failure;
                }

                $delay = max(30, min($failure->retryAfterSeconds ?? 60, 3600));
                Connection::query()->whereKey($connection->id)->update(['throttled_until' => now()->addSeconds($delay)]);
                $this->touch($connection, $newest);

                return $processed;
            }

            foreach ($result->items as $remote) {
                $outcome = $this->ingest->apply($connection, $remote, $startedAt, 'poll');

                if ($outcome === OrderOutcome::Throttled) {
                    $this->touch($connection, $cursor);

                    return $processed;
                }

                if ($outcome === OrderOutcome::NeedsReread) {
                    $this->ingest->ingestExternal($connection->id, $remote->externalId, 'poll');
                }

                $processed++;

                if ($remote->modifiedAt->greaterThan($newest)) {
                    $newest = $remote->modifiedAt;
                }
            }

            $pageCursor = $result->nextCursor;

            if ($pageCursor === null) {
                $this->touch($connection, $newest);

                return $processed;
            }

            $this->touch($connection, $newest);
        }

        $this->touch($connection, $newest);

        return $processed;
    }

    public function isDue(Connection $connection): bool
    {
        if ($connection->throttled_until !== null && $connection->throttled_until->isAfter(now())) {
            return false;
        }

        $updated = DB::table('channels_sync_cursors')
            ->where('tenant_id', $connection->tenant_id)->where('connection_id', $connection->id)->where('stream', self::STREAM)
            ->value('updated_at');

        if ($updated === null) {
            return true;
        }

        return CarbonImmutable::parse((string) $updated)->addMinutes(OrderSettingsData::of($connection)->pollMinutes)->lessThanOrEqualTo(now());
    }

    private function cursor(Connection $connection): CarbonImmutable
    {
        $value = DB::table('channels_sync_cursors')
            ->where('tenant_id', $connection->tenant_id)->where('connection_id', $connection->id)->where('stream', self::STREAM)
            ->value('cursor');

        if (is_string($value) && $value !== '') {
            return CarbonImmutable::parse($value);
        }

        return now()->toImmutable()->subDays(max(1, (int) $this->config->get('channels.orders_initial_days', 1)));
    }

    private function touch(Connection $connection, CarbonImmutable $cursor): void
    {
        DB::table('channels_sync_cursors')->updateOrInsert(
            ['tenant_id' => $connection->tenant_id, 'connection_id' => $connection->id, 'stream' => self::STREAM],
            ['cursor' => $cursor->toIso8601String(), 'updated_at' => now()],
        );
    }
}
