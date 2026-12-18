<?php

declare(strict_types=1);

namespace FountainTrade\Core\Audit;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditFilter;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Audit\AuditLogReader;
use FountainTrade\Core\Contracts\Audit\AuditOrigin;
use FountainTrade\Core\Contracts\Audit\AuditPage;
use FountainTrade\Core\Contracts\Audit\AuditRecord;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\Request;
use JsonException;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class AuditLogger implements AuditLog, AuditLogReader
{
    private const int MAX_LIMIT = 500;

    private const int MAX_PER_PAGE = 100;

    private const int MAX_ACTIONS = 200;

    public function __construct(
        private DatabaseManager $database,
        private Container $container,
        private AuditContextSanitizer $sanitizer,
        private LoggerInterface $logger,
    ) {}

    public function record(AuditEntry $entry): void
    {
        try {
            $now = CarbonImmutable::now();

            $this->database->connection()->table('core_audit_logs')->insert([
                'tenant_id' => $entry->tenantId ?? $this->currentTenantId(),
                'actor_id' => $entry->actorId,
                'actor_type' => $entry->actorType ?? ($entry->actorId === null ? null : 'user'),
                'origin' => $entry->origin->value,
                'action' => $entry->action,
                'subject_type' => $entry->subjectType,
                'subject_id' => $entry->subjectId === null ? null : (string) $entry->subjectId,
                'context' => $this->encodeContext($entry->context),
                'ip' => $entry->ip ?? $this->request()?->ip(),
                'user_agent' => $entry->userAgent ?? $this->requestUserAgent(),
                'occurred_at' => ($entry->occurredAt ?? $now)->format('Y-m-d H:i:s'),
                'created_at' => $now->format('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $exception) {
            $this->logger->error('audit.record_failed', [
                'action' => $entry->action,
                'error' => $exception::class,
            ]);
        }
    }

    /**
     * @return list<AuditRecord>
     */
    public function recent(?int $tenantId = null, int $limit = 50): array
    {
        $tenantId ??= $this->currentTenantId();

        if ($tenantId === null) {
            return [];
        }

        $rows = $this->database->connection()->table('core_audit_logs')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(max(1, min($limit, self::MAX_LIMIT)))
            ->get();

        $records = [];

        foreach ($rows as $row) {
            $record = $this->toRecord($row);

            if ($record instanceof AuditRecord) {
                $records[] = $record;
            }
        }

        return $records;
    }

    public function search(AuditFilter $filter, int $page = 1, int $perPage = 25): AuditPage
    {
        $page = max(1, $page);
        $perPage = max(1, min($perPage, self::MAX_PER_PAGE));
        $tenantId = $this->currentTenantId();

        if ($tenantId === null) {
            return new AuditPage([], $page, $perPage, false);
        }

        $query = $this->database->connection()->table('core_audit_logs')->where('tenant_id', $tenantId);

        if ($filter->action !== null) {
            $query->where('action', $filter->action);
        }

        if ($filter->actorId !== null) {
            $query->where('actor_id', $filter->actorId);
        }

        if ($filter->origin !== null) {
            $query->where('origin', $filter->origin->value);
        }

        if ($filter->from !== null) {
            $query->where('occurred_at', '>=', $filter->from->utc()->format('Y-m-d H:i:s'));
        }

        if ($filter->until !== null) {
            $query->where('occurred_at', '<', $filter->until->utc()->format('Y-m-d H:i:s'));
        }

        $rows = $query
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage + 1)
            ->get();

        $records = [];

        foreach ($rows as $row) {
            $record = $this->toRecord($row);

            if ($record instanceof AuditRecord) {
                $records[] = $record;
            }
        }

        $hasMore = count($rows) > $perPage;

        return new AuditPage(array_slice($records, 0, $perPage), $page, $perPage, $hasMore);
    }

    /**
     * @return list<string>
     */
    public function actions(): array
    {
        $tenantId = $this->currentTenantId();

        if ($tenantId === null) {
            return [];
        }

        return array_values($this->database->connection()->table('core_audit_logs')
            ->where('tenant_id', $tenantId)
            ->distinct()
            ->orderBy('action')
            ->limit(self::MAX_ACTIONS)
            ->pluck('action')
            ->map(static fn (mixed $action): string => (string) $action)
            ->all());
    }

    /**
     * @param  array<string, mixed>  $context
     *
     * @throws JsonException
     */
    private function encodeContext(array $context): string
    {
        return json_encode(
            $this->sanitizer->sanitize($context),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    private function toRecord(mixed $row): ?AuditRecord
    {
        if (! is_object($row)) {
            return null;
        }

        /** @var array<string, mixed> $data */
        $data = (array) $row;

        $action = $data['action'] ?? null;

        if (! is_string($action)) {
            return null;
        }

        $occurredAt = $data['occurred_at'] ?? null;

        if (! is_string($occurredAt)) {
            return null;
        }

        return new AuditRecord(
            id: (int) ($data['id'] ?? 0),
            action: $action,
            tenantId: $this->nullableInt($data['tenant_id'] ?? null),
            actorId: $this->nullableInt($data['actor_id'] ?? null),
            actorType: is_string($data['actor_type'] ?? null) ? $data['actor_type'] : null,
            subjectType: is_string($data['subject_type'] ?? null) ? $data['subject_type'] : null,
            subjectId: is_string($data['subject_id'] ?? null) ? $data['subject_id'] : null,
            context: $this->decodeContext($data['context'] ?? null),
            ip: is_string($data['ip'] ?? null) ? $data['ip'] : null,
            userAgent: is_string($data['user_agent'] ?? null) ? $data['user_agent'] : null,
            occurredAt: CarbonImmutable::parse($occurredAt),
            origin: is_string($data['origin'] ?? null) ? (AuditOrigin::tryFrom($data['origin']) ?? AuditOrigin::Ui) : AuditOrigin::Ui,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeContext(mixed $context): array
    {
        if (! is_string($context) || $context === '') {
            return [];
        }

        try {
            $decoded = json_decode($context, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    private function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function currentTenantId(): ?int
    {
        $tenantId = $this->container->make(TenantContext::class)->currentTenantId();

        return $tenantId !== null && ctype_digit($tenantId) ? (int) $tenantId : null;
    }

    private function request(): ?Request
    {
        if (! app()->bound('request')) {
            return null;
        }

        return request();
    }

    private function requestUserAgent(): ?string
    {
        $userAgent = $this->request()?->userAgent();

        return $userAgent === null || $userAgent === '' ? null : mb_substr($userAgent, 0, 255);
    }
}
