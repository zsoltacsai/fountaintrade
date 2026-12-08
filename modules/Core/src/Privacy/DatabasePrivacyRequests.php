<?php

declare(strict_types=1);

namespace FountainTrade\Core\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Privacy\PrivacyRegimes;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequestClosed;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequestData;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequests;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequestStatus;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequestType;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use LogicException;
use stdClass;

final readonly class DatabasePrivacyRequests implements PrivacyRequests
{
    private const string TABLE = 'core_privacy_requests';

    public function __construct(
        private DatabaseManager $database,
        private PrivacyRegimes $regimes,
        private AuditLog $audit,
    ) {}

    public function open(
        ?int $tenantId,
        PrivacyRequestType $type,
        string $subjectType,
        int|string $subjectId,
        string $channel,
        ?int $requestedBy = null,
    ): PrivacyRequestData {
        return $this->database->transaction(function () use ($tenantId, $type, $subjectType, $subjectId, $channel, $requestedBy): PrivacyRequestData {
            $existing = $this->findOpen($tenantId, $type, $subjectType, $subjectId, lock: true);

            if ($existing !== null) {
                return $existing;
            }

            $regime = $tenantId === null
                ? $this->regimes->forCountry('HU')
                : $this->regimes->forTenant($tenantId);
            $now = CarbonImmutable::now();

            $id = $this->table()->insertGetId([
                'tenant_id' => $tenantId,
                'type' => $type->value,
                'status' => PrivacyRequestStatus::Open->value,
                'subject_type' => $subjectType,
                'subject_id' => (string) $subjectId,
                'regime' => $regime->key->value,
                'channel' => $channel,
                'requested_by' => $requestedBy,
                'received_at' => $now,
                'due_at' => $now->addDays($regime->requestDeadlineDays),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $request = $this->mustFind($id, $tenantId);
            $this->record('opened', $request, $requestedBy);

            return $request;
        });
    }

    public function findOpen(
        ?int $tenantId,
        PrivacyRequestType $type,
        string $subjectType,
        int|string $subjectId,
        bool $lock = false,
    ): ?PrivacyRequestData {
        $query = $this->scoped($tenantId)
            ->where('type', $type->value)
            ->where('status', PrivacyRequestStatus::Open->value)
            ->where('subject_type', $subjectType)
            ->where('subject_id', (string) $subjectId)
            ->orderBy('id');

        $row = ($lock ? $query->lockForUpdate() : $query)->first();

        return $row instanceof stdClass ? $this->hydrate($row) : null;
    }

    public function find(int $id, ?int $tenantId): ?PrivacyRequestData
    {
        $row = $this->scoped($tenantId)->where('id', $id)->first();

        return $row instanceof stdClass ? $this->hydrate($row) : null;
    }

    public function forTenant(int $tenantId): array
    {
        $requests = $this->scoped($tenantId)
            ->orderByRaw('status = ? desc', [PrivacyRequestStatus::Open->value])
            ->orderBy('due_at')
            ->orderBy('id')
            ->get()
            ->map(fn (stdClass $row): PrivacyRequestData => $this->hydrate($row))
            ->all();

        return array_values($requests);
    }

    public function paginateForTenant(int $tenantId, int $page, int $perPage = 25): array
    {
        $perPage = max(1, min(100, $perPage));
        $total = $this->scoped($tenantId)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $lastPage));

        $items = $this->scoped($tenantId)
            ->orderByRaw('status = ? desc', [PrivacyRequestStatus::Open->value])
            ->orderBy('due_at')
            ->orderBy('id')
            ->forPage($page, $perPage)
            ->get()
            ->map(fn (stdClass $row): PrivacyRequestData => $this->hydrate($row))
            ->all();

        return ['items' => array_values($items), 'total' => $total, 'page' => $page, 'last_page' => $lastPage];
    }

    public function complete(int $id, ?int $tenantId, ?int $handledBy, array $outcome = []): PrivacyRequestData
    {
        $request = $this->mustBeOpen($id, $tenantId);
        $now = CarbonImmutable::now();

        $this->scoped($tenantId)->where('id', $id)->update([
            'status' => PrivacyRequestStatus::Completed->value,
            'handled_by' => $handledBy,
            'completed_at' => $now,
            'outcome' => json_encode($outcome, JSON_THROW_ON_ERROR),
            'updated_at' => $now,
        ]);

        $updated = $this->mustFind($id, $tenantId);
        $this->record('completed', $updated, $handledBy, ['late' => $now->greaterThan($request->effectiveDueAt())]);

        return $updated;
    }

    public function reject(int $id, ?int $tenantId, ?int $handledBy, string $reason): PrivacyRequestData
    {
        $this->mustBeOpen($id, $tenantId);
        $now = CarbonImmutable::now();

        $this->scoped($tenantId)->where('id', $id)->update([
            'status' => PrivacyRequestStatus::Rejected->value,
            'handled_by' => $handledBy,
            'completed_at' => $now,
            'rejection_reason' => $reason,
            'updated_at' => $now,
        ]);

        $updated = $this->mustFind($id, $tenantId);
        $this->record('rejected', $updated, $handledBy, ['reason' => $reason]);

        return $updated;
    }

    public function extend(int $id, ?int $tenantId, ?int $handledBy): PrivacyRequestData
    {
        $request = $this->mustBeOpen($id, $tenantId);

        if ($request->extendedUntil !== null) {
            return $request;
        }

        $regime = $tenantId === null
            ? $this->regimes->forCountry('HU')
            : $this->regimes->forTenant($tenantId);

        $this->scoped($tenantId)->where('id', $id)->update([
            'extended_until' => $request->dueAt->addDays($regime->requestExtensionDays),
            'handled_by' => $handledBy,
            'updated_at' => CarbonImmutable::now(),
        ]);
        $this->database->table('core_privacy_request_reminders')->where('request_id', $id)->delete();

        $updated = $this->mustFind($id, $tenantId);
        $this->record('extended', $updated, $handledBy);

        return $updated;
    }

    private function mustBeOpen(int $id, ?int $tenantId): PrivacyRequestData
    {
        $request = $this->mustFind($id, $tenantId);

        if ($request->status->isClosed()) {
            throw PrivacyRequestClosed::forRequest($id);
        }

        return $request;
    }

    private function mustFind(int $id, ?int $tenantId): PrivacyRequestData
    {
        return $this->find($id, $tenantId) ?? throw new LogicException('The privacy request does not exist.');
    }

    private function table(): Builder
    {
        return $this->database->table(self::TABLE);
    }

    private function scoped(?int $tenantId): Builder
    {
        $query = $this->table();

        return $tenantId === null ? $query->whereNull('tenant_id') : $query->where('tenant_id', $tenantId);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function record(string $event, PrivacyRequestData $request, ?int $actorId, array $extra = []): void
    {
        $this->audit->record(new AuditEntry(
            action: self::ACTION_PREFIX.$event,
            tenantId: $request->tenantId,
            actorId: $actorId,
            actorType: $actorId === null ? 'system' : 'user',
            subjectType: 'core_privacy_request',
            subjectId: $request->id,
            context: [
                'type' => $request->type->value,
                'subject_type' => $request->subjectType,
                'regime' => $request->regime,
                ...$extra,
            ],
        ));
    }

    private function hydrate(stdClass $row): PrivacyRequestData
    {
        $outcome = is_string($row->outcome ?? null) ? json_decode($row->outcome, true) : [];

        return new PrivacyRequestData(
            id: (int) $row->id,
            tenantId: $row->tenant_id === null ? null : (int) $row->tenant_id,
            type: PrivacyRequestType::from((string) $row->type),
            status: PrivacyRequestStatus::from((string) $row->status),
            subjectType: (string) $row->subject_type,
            subjectId: ctype_digit((string) $row->subject_id) ? (int) $row->subject_id : (string) $row->subject_id,
            regime: (string) $row->regime,
            channel: (string) $row->channel,
            requestedBy: $row->requested_by === null ? null : (int) $row->requested_by,
            handledBy: $row->handled_by === null ? null : (int) $row->handled_by,
            receivedAt: CarbonImmutable::parse((string) $row->received_at),
            dueAt: CarbonImmutable::parse((string) $row->due_at),
            extendedUntil: $row->extended_until === null ? null : CarbonImmutable::parse((string) $row->extended_until),
            completedAt: $row->completed_at === null ? null : CarbonImmutable::parse((string) $row->completed_at),
            rejectionReason: $row->rejection_reason === null ? null : (string) $row->rejection_reason,
            outcome: is_array($outcome) ? $outcome : [],
        );
    }
}
