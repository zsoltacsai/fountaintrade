<?php

declare(strict_types=1);

namespace FountainTrade\Core\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequestStatus;
use FountainTrade\Core\Contracts\Tenancy\TenantOwners;
use FountainTrade\Core\Notifications\PrivacyDeadlineNotification;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Query\Builder;
use stdClass;

final readonly class PrivacyDeadlineReminders
{
    private const string TABLE = 'core_privacy_requests';

    public function __construct(
        private DatabaseManager $database,
        private ConfigRepository $config,
        private NotificationCenter $notifications,
        private TenantOwners $owners,
    ) {}

    /**
     * @return array{due_soon: int, overdue: int}
     */
    public function send(?CarbonImmutable $now = null, bool $dryRun = false): array
    {
        $now ??= CarbonImmutable::now();
        $sent = ['due_soon' => 0, 'overdue' => 0];
        $horizon = $now->addDays($this->reminderDays());

        foreach ($this->openRequests() as $row) {
            $due = CarbonImmutable::parse((string) ($row->extended_until ?? $row->due_at));
            $event = $this->eventFor($row, $due, $now, $horizon);

            if ($event === null) {
                continue;
            }

            if ($dryRun) {
                $sent[$event]++;

                continue;
            }

            $column = $event === 'overdue' ? 'overdue_notified_at' : 'reminded_at';
            $claimed = $this->table()->where('id', $row->id)->whereNull($column)->update([$column => $now]);

            if ($claimed === 0) {
                continue;
            }

            $sent[$event]++;
            $this->notify((int) $row->tenant_id, $event, (string) $row->type, $due);
        }

        return $sent;
    }

    /**
     * @return 'due_soon'|'overdue'|null
     */
    private function eventFor(stdClass $row, CarbonImmutable $due, CarbonImmutable $now, CarbonImmutable $horizon): ?string
    {
        if ($due->lessThan($now)) {
            return $row->overdue_notified_at === null ? 'overdue' : null;
        }

        if ($due->lessThanOrEqualTo($horizon)) {
            return $row->reminded_at === null ? 'due_soon' : null;
        }

        return null;
    }

    /**
     * @return iterable<stdClass>
     */
    private function openRequests(): iterable
    {
        return $this->table()
            ->join('tenants', 'tenants.id', '=', self::TABLE.'.tenant_id')
            ->whereNull('tenants.deleted_at')
            ->where(self::TABLE.'.status', PrivacyRequestStatus::Open->value)
            ->select(self::TABLE.'.*')
            ->orderBy(self::TABLE.'.id')
            ->cursor();
    }

    private function notify(int $tenantId, string $event, string $type, CarbonImmutable $due): void
    {
        $replace = [
            'type' => __('core::privacy.requests.types.'.$type),
            'date' => $due->toDateString(),
        ];

        foreach ($this->owners->of($tenantId) as $owner) {
            $this->notifications->send($owner, new PrivacyDeadlineNotification($event, $replace), $tenantId);
        }
    }

    private function reminderDays(): int
    {
        return max(1, (int) $this->config->get('core_retention.request_reminder_days', 7));
    }

    private function table(): Builder
    {
        return $this->database->table(self::TABLE);
    }
}
