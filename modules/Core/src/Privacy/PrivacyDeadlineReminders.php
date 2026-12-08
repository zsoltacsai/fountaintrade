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

    private const string REMINDERS_TABLE = 'core_privacy_request_reminders';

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
        $dueSoon = 0;
        $overdue = 0;
        $horizon = $now->addDays($this->reminderDays());

        foreach ($this->openRequests() as $row) {
            $due = CarbonImmutable::parse((string) ($row->extended_until ?? $row->due_at));
            $event = $this->eventFor($row, $due, $now, $horizon);

            if ($event === null) {
                continue;
            }

            if ($dryRun) {
                if ($event === 'overdue') {
                    $overdue++;
                } else {
                    $dueSoon++;
                }

                continue;
            }

            $claimed = $this->database->table(self::REMINDERS_TABLE)->insertOrIgnore([
                'request_id' => $row->id,
                'kind' => $event,
                'sent_at' => $now,
            ]);

            if ($claimed === 0) {
                continue;
            }

            if ($event === 'overdue') {
                $overdue++;
            } else {
                $dueSoon++;
            }

            $this->notify((int) $row->tenant_id, $event, (string) $row->type, $due);
        }

        return ['due_soon' => $dueSoon, 'overdue' => $overdue];
    }

    /**
     * @return 'due_soon'|'overdue'|null
     */
    private function eventFor(stdClass $row, CarbonImmutable $due, CarbonImmutable $now, CarbonImmutable $horizon): ?string
    {
        $event = match (true) {
            $due->lessThan($now) => 'overdue',
            $due->lessThanOrEqualTo($horizon) => 'due_soon',
            default => null,
        };

        if ($event === null) {
            return null;
        }

        $alreadySent = $this->database->table(self::REMINDERS_TABLE)
            ->where('request_id', $row->id)
            ->where('kind', $event)
            ->exists();

        return $alreadySent ? null : $event;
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
