<?php

declare(strict_types=1);

namespace FountainTrade\Core\Audit;

use App\Models\User;
use FountainTrade\Core\Contracts\Audit\AuditRecord;
use FountainTrade\Core\Contracts\I18n\IntlFormatter;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Core\Models\TenantUser;

final readonly class AuditEntryPresenter
{
    private const int MAX_VALUE_LENGTH = 120;

    private const int MAX_LIST_ITEMS = 50;

    private const array DETAIL_KEYS = [
        'role', 'system_role', 'previous_plan', 'new_plan', 'previous_addons', 'new_addons',
        'module', 'flag', 'scope', 'previous', 'current', 'changed_fields', 'set', 'changed', 'removed',
        'previous_timezone', 'timezone', 'automatic', 'country_code', 'type', 'key', 'currency',
        'payment_method', 'net_total', 'vat_total', 'gross_total', 'amount',
        'invitation_id', 'replaced_invitation_ids',
        'purpose', 'count', 'fields', 'filtered',
    ];

    private const array ROLE_DETAIL_KEYS = ['name', 'previous_name', 'permissions'];

    public function __construct(
        private IntlFormatter $intl,
        private TenantTimezone $timezones,
        private TenantContext $tenant,
    ) {}

    /**
     * @param  list<AuditRecord>  $records
     * @return list<array{id: int, action: string, subject_type: string|null, subject_id: string|null, actor: array{kind: string, id: int|null, name: string|null}, details: list<array{key: string, value: mixed}>, occurred_at: string, occurred_at_formatted: string}>
     */
    public function present(array $records): array
    {
        $names = $this->memberNames($this->referencedUserIds($records));
        $timezone = $this->timezones->current();
        $locale = app()->getLocale();

        return array_map(fn (AuditRecord $record): array => [
            'id' => $record->id,
            'action' => $record->action,
            'subject_type' => $record->subjectType,
            'subject_id' => $record->subjectId,
            'actor' => $this->actor($record, $names),
            'details' => $this->details($record, $names),
            'occurred_at' => $record->occurredAt->toIso8601String(),
            'occurred_at_formatted' => $this->intl->formatDateTime($record->occurredAt, $locale, $timezone),
        ], $records);
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function members(): array
    {
        $tenantId = $this->currentTenantId();

        if ($tenantId === null) {
            return [];
        }

        $userIds = TenantUser::query()->where('tenant_id', $tenantId)->pluck('user_id')->all();

        return array_values(User::query()
            ->whereIn('id', $userIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (User $user): array => ['id' => $user->id, 'name' => $user->name])
            ->all());
    }

    /**
     * @param  array<int, string>  $names
     * @return array{kind: string, id: int|null, name: string|null}
     */
    private function actor(AuditRecord $record, array $names): array
    {
        if ($record->actorType === 'system') {
            return ['kind' => 'system', 'id' => null, 'name' => null];
        }

        if ($record->actorId === null) {
            return ['kind' => 'unknown', 'id' => null, 'name' => null];
        }

        return ['kind' => 'user', 'id' => $record->actorId, 'name' => $names[$record->actorId] ?? null];
    }

    /**
     * @param  array<int, string>  $names
     * @return list<array{key: string, value: mixed}>
     */
    private function details(AuditRecord $record, array $names): array
    {
        $allowed = self::DETAIL_KEYS;

        if (str_starts_with($record->action, 'role.')) {
            $allowed = [...$allowed, ...self::ROLE_DETAIL_KEYS];
        }

        $details = [];

        foreach ($record->context as $key => $value) {
            if ($key === 'user_id' && is_int($value)) {
                $details[] = ['key' => 'user', 'value' => $names[$value] ?? '#'.$value];

                continue;
            }

            if (! in_array($key, $allowed, true)) {
                continue;
            }

            $presented = $this->value($value);

            if ($presented !== null) {
                $details[] = ['key' => $key, 'value' => $presented];
            }
        }

        return $details;
    }

    /**
     * @return string|int|float|bool|list<string>|null
     */
    private function value(mixed $value): string|int|float|bool|array|null
    {
        if (is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }

        if (is_string($value)) {
            return mb_substr($value, 0, self::MAX_VALUE_LENGTH);
        }

        if (is_array($value) && array_is_list($value)) {
            $items = [];

            foreach (array_slice($value, 0, self::MAX_LIST_ITEMS) as $item) {
                if (is_string($item) || is_int($item)) {
                    $items[] = mb_substr((string) $item, 0, self::MAX_VALUE_LENGTH);
                }
            }

            return $items;
        }

        return null;
    }

    /**
     * @param  list<AuditRecord>  $records
     * @return list<int>
     */
    private function referencedUserIds(array $records): array
    {
        $ids = [];

        foreach ($records as $record) {
            if ($record->actorType !== 'system' && $record->actorId !== null) {
                $ids[$record->actorId] = true;
            }

            $userId = $record->context['user_id'] ?? null;

            if (is_int($userId)) {
                $ids[$userId] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, string>
     */
    private function memberNames(array $userIds): array
    {
        $tenantId = $this->currentTenantId();

        if ($userIds === [] || $tenantId === null) {
            return [];
        }

        $memberIds = TenantUser::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('user_id', $userIds)
            ->pluck('user_id')
            ->all();

        $names = [];

        foreach (User::query()->whereIn('id', $memberIds)->get(['id', 'name']) as $user) {
            $names[$user->id] = $user->name;
        }

        return $names;
    }

    private function currentTenantId(): ?int
    {
        $tenantId = $this->tenant->currentTenantId();

        return $tenantId !== null && ctype_digit($tenantId) ? (int) $tenantId : null;
    }
}
