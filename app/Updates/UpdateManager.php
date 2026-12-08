<?php

declare(strict_types=1);

namespace App\Updates;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use Illuminate\Cache\Repository as Cache;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;

final readonly class UpdateManager
{
    public const string PENDING_KEY = 'updates.pending';

    private const string LOCK_KEY = 'updates.submit';

    private const int LAPSE_GRACE_SECONDS = 60;

    public function __construct(
        private UpdateStatusReader $status,
        private UpdateRequestWriter $writer,
        private AuditLog $audit,
        private Cache $cache,
        private string $currentVersion,
        private int $pendingTtl,
        private int $requestTtl,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $current = $this->status->current();
        $pending = $this->pending();
        $agent = $this->status->agent();

        return [
            'configured' => $this->writer->configured(),
            'version' => $this->currentVersion,
            'agent' => $agent,
            'current' => $current,
            'available' => $this->availableReleases(),
            'checked_at' => $this->status->available()['checked_at'] ?? null,
            'check_error' => $this->status->available()['error'] ?? null,
            'notice' => $this->status->notice(),
            'history' => array_slice($this->status->history(), 0, 20),
            'pending' => $pending,
            'busy' => $this->busy($current, $pending),
        ];
    }

    public function check(int $actorId, string $actorEmail, ?string $ip): string
    {
        return $this->guarded('check', $actorId, $ip, function () use ($actorId, $actorEmail, $ip): string {
            $this->ensureReady();

            return $this->submit('check', null, $actorId, $actorEmail, $ip);
        });
    }

    public function install(string $version, int $actorId, string $actorEmail, ?string $ip): string
    {
        return $this->guarded('deploy', $actorId, $ip, function () use ($version, $actorId, $actorEmail, $ip): string {
            $this->ensureReady();

            $release = collect($this->availableReleases())->firstWhere('version', $version);

            if (! is_array($release)) {
                throw UpdateRequestRefused::because('unknown_version');
            }

            if (($release['installable'] ?? false) !== true) {
                throw UpdateRequestRefused::because('not_installable');
            }

            return $this->submit('deploy', $version, $actorId, $actorEmail, $ip);
        });
    }

    public function syncHostFiles(string $version, int $actorId, string $actorEmail, ?string $ip): string
    {
        return $this->guarded('sync', $actorId, $ip, function () use ($version, $actorId, $actorEmail, $ip): string {
            $this->ensureReady();

            $release = collect($this->availableReleases())->firstWhere('version', $version);

            if (! is_array($release)) {
                throw UpdateRequestRefused::because('unknown_version');
            }

            $hostFiles = $release['host_files'] ?? null;

            if (is_array($hostFiles) && ($hostFiles['changed'] ?? []) === []) {
                throw UpdateRequestRefused::because('nothing_to_sync');
            }

            return $this->submit('sync', $version, $actorId, $actorEmail, $ip);
        });
    }

    public function rollback(int $actorId, string $actorEmail, ?string $ip): string
    {
        return $this->guarded('rollback', $actorId, $ip, function () use ($actorId, $actorEmail, $ip): string {
            $this->ensureReady();

            if (($this->status->current()['inactive'] ?? null) === null) {
                throw UpdateRequestRefused::because('nothing_to_roll_back_to');
            }

            return $this->submit('rollback', null, $actorId, $actorEmail, $ip);
        });
    }

    public function recordRejected(string $action, ?int $actorId, ?string $ip, string $reason): void
    {
        $this->audit->record(new AuditEntry(
            action: 'platform.update.'.$action.'_rejected',
            actorId: $actorId,
            actorType: 'user',
            subjectType: 'update_request',
            context: ['reason' => $reason],
            ip: $ip,
        ));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function pending(): ?array
    {
        $entry = $this->cache->get(self::PENDING_KEY);

        if (! is_array($entry) || ! is_string($entry['id'] ?? null)) {
            return null;
        }

        $result = $this->status->requestResult($entry['id']);

        if ($result !== null) {
            $this->cache->forget(self::PENDING_KEY);
        }

        return $entry + ['result' => $result];
    }

    /**
     * @param  callable(): string  $callback
     */
    private function guarded(string $action, int $actorId, ?string $ip, callable $callback): string
    {
        try {
            return $this->exclusive($callback);
        } catch (UpdateRequestRefused $refusal) {
            $this->audit->record(new AuditEntry(
                action: 'platform.update.'.$action.'_refused',
                actorId: $actorId,
                actorType: 'user',
                subjectType: 'update_request',
                context: ['reason' => $refusal->reason],
                ip: $ip,
            ));

            throw $refusal;
        }
    }

    /**
     * @param  callable(): string  $callback
     */
    private function exclusive(callable $callback): string
    {
        $store = $this->cache->getStore();

        if (! $store instanceof LockProvider) {
            return $callback();
        }

        try {
            return (string) $store->lock(self::LOCK_KEY, 15)->block(5, $callback);
        } catch (LockTimeoutException) {
            throw UpdateRequestRefused::because('busy');
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function availableReleases(): array
    {
        $releases = $this->status->available()['releases'] ?? [];

        return is_array($releases) ? array_values(array_filter($releases, is_array(...))) : [];
    }

    /**
     * @param  array<string, mixed>|null  $current
     * @param  array<string, mixed>|null  $pending
     */
    private function busy(?array $current, ?array $pending): bool
    {
        if (($current['running'] ?? false) === true) {
            return true;
        }

        return $pending !== null && $pending['result'] === null && ! $this->lapsed($pending);
    }

    /**
     * @param  array<string, mixed>  $pending
     */
    private function lapsed(array $pending): bool
    {
        $requestedAt = is_string($pending['requested_at'] ?? null) ? CarbonImmutable::parse($pending['requested_at']) : null;

        return $requestedAt !== null && $requestedAt->addSeconds($this->requestTtl + self::LAPSE_GRACE_SECONDS)->isPast();
    }

    private function ensureReady(): void
    {
        if (! $this->writer->configured()) {
            throw UpdateRequestRefused::because('not_configured');
        }

        if (! $this->status->agent()['online']) {
            throw UpdateRequestRefused::because('agent_offline');
        }

        $current = $this->status->current();

        if (($current['installed'] ?? false) !== true) {
            throw UpdateRequestRefused::because('not_installed');
        }

        if ($this->busy($current, $this->pending())) {
            throw UpdateRequestRefused::because('busy');
        }
    }

    private function submit(string $action, ?string $version, int $actorId, string $actorEmail, ?string $ip): string
    {
        try {
            $id = $this->writer->write($action, $version, $actorEmail);
        } catch (UpdatesNotConfigured) {
            throw UpdateRequestRefused::because('inbox_unavailable');
        }

        $this->cache->put(self::PENDING_KEY, [
            'id' => $id,
            'action' => $action,
            'version' => $version,
            'requested_at' => CarbonImmutable::now()->toIso8601String(),
        ], $this->pendingTtl);

        $this->audit->record(new AuditEntry(
            action: 'platform.update.'.$action.'_requested',
            actorId: $actorId,
            actorType: 'user',
            subjectType: 'update_request',
            subjectId: $id,
            context: array_filter(['version' => $version, 'from_version' => $this->currentVersion]),
            ip: $ip,
        ));

        return $id;
    }
}
