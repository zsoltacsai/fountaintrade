<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Notifications;

use App\Models\User;

interface NotificationInbox
{
    public function unreadCount(User $user): int;

    public function page(User $user, int $page = 1, int $perPage = 20, bool $unreadOnly = false): NotificationPage;

    public function markRead(User $user, string $notificationId): bool;

    public function markAllRead(User $user): int;
}
