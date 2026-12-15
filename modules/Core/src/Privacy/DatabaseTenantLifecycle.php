<?php

declare(strict_types=1);

namespace FountainTrade\Core\Privacy;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccess;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessKind;
use FountainTrade\Core\Contracts\Privacy\PersonalDataAccessLog;
use FountainTrade\Core\Contracts\Privacy\PersonalDataExport;
use FountainTrade\Core\Contracts\Privacy\PersonalDataExportRenderer;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycle;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycleRequestData;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycleStatus;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycleType;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantOwners;
use FountainTrade\Core\Jobs\BuildTenantExport;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Notifications\TenantLifecycleNotification;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use LogicException;
use RuntimeException;
use stdClass;
use Throwable;

final readonly class DatabaseTenantLifecycle implements TenantLifecycle
{
    private const string TABLE = 'core_tenant_lifecycle_requests';

    public function __construct(
        private DatabaseManager $database,
        private Container $container,
        private ConfigRepository $config,
        private Filesystems $files,
        private AuditLog $audit,
        private PersonalDataAccessLog $accessLog,
        private PersonalDataExportRenderer $renderer,
        private NotificationCenter $notifications,
        private TenantOwners $owners,
        private ManagesTenantContext $context,
    ) {}

    public function requestExport(int $tenantId, int $userId): TenantLifecycleRequestData
    {
        [$request, $created] = $this->database->transaction(function () use ($tenantId, $userId): array {
            $this->lockTenant($tenantId);
            $existing = $this->active($tenantId, TenantLifecycleType::Export);

            if ($existing !== null && ! $this->isStale($existing)) {
                return [$existing, false];
            }

            if ($existing !== null) {
                $this->failStale($existing);
            }

            return [$this->insert($tenantId, TenantLifecycleType::Export, TenantLifecycleStatus::Pending, $userId, null), true];
        });

        if (! $created) {
            return $request;
        }

        $this->record('export.requested', $request, $userId);

        BuildTenantExport::dispatch($tenantId, $request->id)->afterCommit();

        return $request;
    }

    public function requestDeletion(int $tenantId, int $userId): TenantLifecycleRequestData
    {
        $scheduledFor = CarbonImmutable::now()->addDays($this->graceDays());

        [$request, $created] = $this->database->transaction(function () use ($tenantId, $userId, $scheduledFor): array {
            $this->lockTenant($tenantId);
            $existing = $this->pendingDeletion($tenantId);

            if ($existing !== null) {
                return [$existing, false];
            }

            return [$this->insert($tenantId, TenantLifecycleType::Deletion, TenantLifecycleStatus::Pending, $userId, $scheduledFor), true];
        });

        if (! $created) {
            return $request;
        }

        $this->record('deletion.requested', $request, $userId, ['scheduled_for' => $scheduledFor->toIso8601String()]);
        $this->notifyOwners($tenantId, 'deletion_scheduled', [], $request->scheduledFor);

        return $request;
    }

    public function cancelDeletion(int $tenantId, int $userId): bool
    {
        $pending = $this->database->transaction(function () use ($tenantId): ?TenantLifecycleRequestData {
            $this->lockTenant($tenantId);
            $pending = $this->pendingDeletion($tenantId);

            if ($pending === null) {
                return null;
            }

            $this->table()->where('id', $pending->id)->update([
                'status' => TenantLifecycleStatus::Cancelled->value,
                'completed_at' => CarbonImmutable::now(),
                'updated_at' => CarbonImmutable::now(),
            ]);

            return $pending;
        });

        if ($pending === null) {
            return false;
        }

        $this->record('deletion.cancelled', $pending, $userId);
        $this->notifyOwners($tenantId, 'deletion_cancelled', []);

        return true;
    }

    public function pendingDeletion(int $tenantId): ?TenantLifecycleRequestData
    {
        return $this->active($tenantId, TenantLifecycleType::Deletion);
    }

    public function forTenant(int $tenantId): array
    {
        $rows = $this->table()
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (stdClass $row): TenantLifecycleRequestData => $this->hydrate($row))
            ->all();

        return array_values($rows);
    }

    public function find(int $tenantId, int $requestId): ?TenantLifecycleRequestData
    {
        $row = $this->table()->where('tenant_id', $tenantId)->where('id', $requestId)->first();

        return $row instanceof stdClass ? $this->hydrate($row) : null;
    }

    public function exportContents(int $tenantId, int $requestId): ?string
    {
        $row = $this->table()
            ->where('tenant_id', $tenantId)
            ->where('id', $requestId)
            ->where('type', TenantLifecycleType::Export->value)
            ->where('status', TenantLifecycleStatus::Ready->value)
            ->where('expires_at', '>', CarbonImmutable::now())
            ->first();

        if (! $row instanceof stdClass || ! is_string($row->file_path)) {
            return null;
        }

        $disk = $this->files->disk($this->disk());

        if (! $disk->exists($row->file_path)) {
            return null;
        }

        $contents = $disk->get($row->file_path);

        if (! is_string($contents)) {
            return null;
        }

        $request = $this->hydrate($row);
        $this->accessLog->record(new PersonalDataAccess(
            kind: PersonalDataAccessKind::Exported,
            subjectType: 'tenant',
            subjectId: $tenantId,
            count: (int) ($request->outcome['records'] ?? 0),
            purpose: 'tenant_export',
            fields: array_values(array_map('strval', (array) ($request->outcome['sources'] ?? []))),
            tenantId: $tenantId,
        ));

        return $contents;
    }

    public function buildExport(int $tenantId, int $requestId): void
    {
        $request = $this->find($tenantId, $requestId);

        if ($request === null || $request->type !== TenantLifecycleType::Export || $request->status !== TenantLifecycleStatus::Pending) {
            return;
        }

        try {
            $exports = $this->context->runAs($tenantId, fn (): array => $this->collect($tenantId));
            $contents = $this->renderer->json($exports);
            $path = 'tenant-exports/'.$tenantId.'/'.$requestId.'-'.bin2hex(random_bytes(8)).'.json';
            if ($this->files->disk($this->disk())->put($path, $contents) !== true) {
                throw new RuntimeException('The tenant export could not be written to the storage disk.');
            }
        } catch (Throwable $error) {
            report($error);
            $this->table()->where('id', $requestId)->update([
                'status' => TenantLifecycleStatus::Failed->value,
                'outcome' => json_encode(['error' => $error::class], JSON_THROW_ON_ERROR),
                'updated_at' => CarbonImmutable::now(),
            ]);
            $this->record('export.failed', $request, null);

            return;
        }

        $now = CarbonImmutable::now();
        $this->table()->where('id', $requestId)->update([
            'status' => TenantLifecycleStatus::Ready->value,
            'file_path' => $path,
            'expires_at' => $now->addDays($this->exportDays()),
            'completed_at' => $now,
            'outcome' => json_encode([
                'sources' => array_map(static fn (PersonalDataExport $export): string => $export->source, $exports),
                'records' => array_sum(array_map(static fn (PersonalDataExport $export): int => count($export->records), $exports)),
            ], JSON_THROW_ON_ERROR),
            'updated_at' => $now,
        ]);

        $this->record('export.ready', $request, null);

        $requester = $request->requestedBy === null ? null : User::query()->find($request->requestedBy);

        if ($requester instanceof User) {
            $this->notifications->send($requester, new TenantLifecycleNotification('export_ready', ['days' => (string) $this->exportDays()], $requester->preferredLocale()), $tenantId);
        }
    }

    public function purgeDue(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $due = $this->table()
            ->where('type', TenantLifecycleType::Deletion->value)
            ->where('status', TenantLifecycleStatus::Pending->value)
            ->where('scheduled_for', '<=', $now)
            ->orderBy('id')
            ->get()
            ->map(fn (stdClass $row): TenantLifecycleRequestData => $this->hydrate($row))
            ->all();

        $purged = [];

        foreach ($due as $request) {
            if ($this->execute($request)) {
                $purged[] = $request->tenantId;
            }
        }

        return $purged;
    }

    public function pruneExports(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $rows = $this->table()
            ->where('type', TenantLifecycleType::Export->value)
            ->where('status', TenantLifecycleStatus::Ready->value)
            ->where('expires_at', '<=', $now)
            ->get();

        foreach ($rows as $row) {
            if (is_string($row->file_path)) {
                $this->files->disk($this->disk())->delete($row->file_path);
            }

            $this->table()->where('id', $row->id)->update([
                'status' => TenantLifecycleStatus::Expired->value,
                'file_path' => null,
                'updated_at' => $now,
            ]);
        }

        return $rows->count();
    }

    private function execute(TenantLifecycleRequestData $request): bool
    {
        $erasers = array_values(array_filter(
            iterator_to_array($this->container->tagged(TenantDataEraser::ERASER_TAG), false),
            static fn (mixed $eraser): bool => $eraser instanceof TenantDataEraser,
        ));
        usort($erasers, static fn (TenantDataEraser $left, TenantDataEraser $right): int => $left->priority() <=> $right->priority());

        try {
            $executed = $this->database->transaction(function () use ($erasers, $request): bool {
                $this->lockTenant($request->tenantId);
                $current = $this->table()->where('id', $request->id)->lockForUpdate()->first();

                if (! $current instanceof stdClass || $current->status !== TenantLifecycleStatus::Pending->value) {
                    return false;
                }

                $outcomes = $this->context->runAs($request->tenantId, static function () use ($erasers, $request): array {
                    $outcomes = [];

                    foreach ($erasers as $eraser) {
                        $outcomes[] = $eraser->eraseTenant($request->tenantId);
                    }

                    return $outcomes;
                });

                Tenant::query()->whereKey($request->tenantId)->first()?->delete();
                $now = CarbonImmutable::now();
                $this->table()->where('id', $request->id)->update([
                    'status' => TenantLifecycleStatus::Completed->value,
                    'completed_at' => $now,
                    'outcome' => json_encode(['erasure' => array_map(static fn (ErasureOutcome $outcome): array => $outcome->toArray(), $outcomes)], JSON_THROW_ON_ERROR),
                    'updated_at' => $now,
                ]);

                return true;
            });
        } catch (Throwable $error) {
            report($error);
            $this->record('deletion.failed', $request, null, ['error' => $error::class]);

            return false;
        }

        if (! $executed) {
            return false;
        }

        $this->record('deletion.executed', $request, null);

        return true;
    }

    private function lockTenant(int $tenantId): void
    {
        $this->database->table('tenants')->where('id', $tenantId)->lockForUpdate()->value('id');
    }

    private function isStale(TenantLifecycleRequestData $request): bool
    {
        return $request->requestedAt->addHours($this->staleHours())->isPast();
    }

    private function failStale(TenantLifecycleRequestData $request): void
    {
        $this->table()->where('id', $request->id)->update([
            'status' => TenantLifecycleStatus::Failed->value,
            'outcome' => json_encode(['error' => 'stale'], JSON_THROW_ON_ERROR),
            'updated_at' => CarbonImmutable::now(),
        ]);
        $this->record('export.failed', $request, null, ['reason' => 'stale']);
    }

    /**
     * @return list<PersonalDataExport>
     */
    private function collect(int $tenantId): array
    {
        $exports = [];

        foreach ($this->container->tagged(TenantPersonalDataSource::SOURCE_TAG) as $source) {
            if ($source instanceof TenantPersonalDataSource) {
                $exports[] = $source->collectForTenant($tenantId);
            }
        }

        return $exports;
    }

    private function active(int $tenantId, TenantLifecycleType $type): ?TenantLifecycleRequestData
    {
        $row = $this->table()
            ->where('tenant_id', $tenantId)
            ->where('type', $type->value)
            ->where('status', TenantLifecycleStatus::Pending->value)
            ->orderByDesc('id')
            ->first();

        return $row instanceof stdClass ? $this->hydrate($row) : null;
    }

    private function insert(int $tenantId, TenantLifecycleType $type, TenantLifecycleStatus $status, ?int $userId, ?CarbonImmutable $scheduledFor): TenantLifecycleRequestData
    {
        $now = CarbonImmutable::now();
        $id = $this->table()->insertGetId([
            'tenant_id' => $tenantId,
            'type' => $type->value,
            'status' => $status->value,
            'requested_by' => $userId,
            'requested_at' => $now,
            'scheduled_for' => $scheduledFor,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->find($tenantId, $id) ?? throw new LogicException('The lifecycle request was not stored.');
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function notifyOwners(int $tenantId, string $event, array $replace, ?CarbonImmutable $date = null): void
    {
        foreach ($this->owners->of($tenantId) as $owner) {
            $this->notifications->send($owner, new TenantLifecycleNotification($event, $replace, $owner->preferredLocale(), $date), $tenantId);
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function record(string $event, TenantLifecycleRequestData $request, ?int $actorId, array $extra = []): void
    {
        $this->audit->record(new AuditEntry(
            action: self::ACTION_PREFIX.$event,
            tenantId: $request->tenantId,
            actorId: $actorId,
            actorType: $actorId === null ? 'system' : 'user',
            subjectType: 'core_tenant_lifecycle_request',
            subjectId: $request->id,
            context: $extra,
        ));
    }

    private function graceDays(): int
    {
        return max(0, (int) $this->config->get('core_retention.tenant_delete_grace_days', 30));
    }

    private function exportDays(): int
    {
        return max(1, (int) $this->config->get('core_retention.tenant_export_days', 7));
    }

    private function staleHours(): int
    {
        return max(1, (int) $this->config->get('core_retention.tenant_export_stale_hours', 2));
    }

    private function disk(): string
    {
        $disk = $this->config->get('core_privacy.export_disk');

        return is_string($disk) && $disk !== '' ? $disk : (string) $this->config->get('filesystems.default', 'local');
    }

    private function table(): Builder
    {
        return $this->database->table(self::TABLE);
    }

    private function hydrate(stdClass $row): TenantLifecycleRequestData
    {
        $outcome = is_string($row->outcome ?? null) ? json_decode($row->outcome, true) : [];
        $date = static fn (mixed $value): ?CarbonImmutable => $value === null ? null : CarbonImmutable::parse((string) $value);

        return new TenantLifecycleRequestData(
            id: (int) $row->id,
            tenantId: (int) $row->tenant_id,
            type: TenantLifecycleType::from((string) $row->type),
            status: TenantLifecycleStatus::from((string) $row->status),
            requestedBy: $row->requested_by === null ? null : (int) $row->requested_by,
            requestedAt: CarbonImmutable::parse((string) $row->requested_at),
            scheduledFor: $date($row->scheduled_for),
            expiresAt: $date($row->expires_at),
            completedAt: $date($row->completed_at),
            outcome: is_array($outcome) ? $outcome : [],
        );
    }
}
