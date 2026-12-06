<?php

declare(strict_types=1);

namespace FountainTrade\Core\Notifications;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Notifications\NotificationInbox;
use FountainTrade\Core\Contracts\Notifications\NotificationItem;
use FountainTrade\Core\Contracts\Notifications\NotificationPage;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Models\CoreNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final readonly class DatabaseNotificationInbox implements NotificationInbox
{
    private const int MAX_PER_PAGE = 100;

    private const int MAX_TEXT_LENGTH = 500;

    public function __construct(private TenantContext $tenant) {}

    public function unreadCount(User $user): int
    {
        if (! $this->hasTenant()) {
            return 0;
        }

        return $this->forUser($user)->whereNull('read_at')->count();
    }

    public function page(User $user, int $page = 1, int $perPage = 20, bool $unreadOnly = false): NotificationPage
    {
        $page = max(1, $page);
        $perPage = max(1, min($perPage, self::MAX_PER_PAGE));

        if (! $this->hasTenant()) {
            return new NotificationPage([], $page, $perPage, false);
        }

        $rows = $this->forUser($user)
            ->when($unreadOnly, static fn (Builder $query): Builder => $query->whereNull('read_at'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage + 1)
            ->get();

        $items = array_values($rows->take($perPage)
            ->map(fn (CoreNotification $notification): NotificationItem => $this->toItem($notification))
            ->all());

        return new NotificationPage($items, $page, $perPage, $rows->count() > $perPage);
    }

    public function markRead(User $user, string $notificationId): bool
    {
        if (! $this->hasTenant() || ! Str::isUuid($notificationId)) {
            return false;
        }

        $notification = $this->forUser($user)->whereKey($notificationId)->first();

        if (! $notification instanceof CoreNotification) {
            return false;
        }

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        return true;
    }

    public function markAllRead(User $user): int
    {
        if (! $this->hasTenant()) {
            return 0;
        }

        return $this->forUser($user)->whereNull('read_at')->update(['read_at' => now()]);
    }

    /**
     * @return Builder<CoreNotification>
     */
    private function forUser(User $user): Builder
    {
        return CoreNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey());
    }

    private function toItem(CoreNotification $notification): NotificationItem
    {
        $data = $notification->data;

        return new NotificationItem(
            id: (string) $notification->getKey(),
            title: $this->text($data['title'] ?? null),
            body: $this->text($data['body'] ?? null),
            url: $this->internalPath($data['url'] ?? null),
            readAt: $notification->read_at === null ? null : CarbonImmutable::instance($notification->read_at),
            createdAt: CarbonImmutable::instance($notification->created_at ?? now()),
        );
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? Str::limit(trim($value), self::MAX_TEXT_LENGTH, '…') : '';
    }

    private function internalPath(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('#^/(?![/\\\\])[A-Za-z0-9/_\-.?=&%\#]*$#', $value)) {
            return null;
        }

        return $value;
    }

    private function hasTenant(): bool
    {
        $tenantId = $this->tenant->currentTenantId();

        return $tenantId !== null && ctype_digit($tenantId);
    }
}
