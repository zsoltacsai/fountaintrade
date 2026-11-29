<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Notifications;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notification;

interface NotificationCenter
{
    public function send(User $recipient, Notification $notification, ?int $tenantId = null): void;

    /**
     * @return class-string<Model>
     */
    public function notificationModel(): string;
}
