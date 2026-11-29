<?php

declare(strict_types=1);

namespace FountainTrade\Core\Notifications;

use App\Models\User;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Models\CoreNotification;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Notifications\Notification;

final readonly class NotificationService implements NotificationCenter
{
    public function __construct(
        private Dispatcher $dispatcher,
        private ManagesTenantContext $tenants,
        private TenantContext $currentTenant,
    ) {}

    public function send(User $recipient, Notification $notification, ?int $tenantId = null): void
    {
        $tenantId ??= $this->currentTenantId();

        if ($tenantId === null) {
            throw MissingTenantContext::forModel(CoreNotification::class);
        }

        $this->tenants->runAs($tenantId, function () use ($recipient, $notification): void {
            $this->dispatcher->send($recipient, $notification);
        });
    }

    /**
     * @return class-string<CoreNotification>
     */
    public function notificationModel(): string
    {
        return CoreNotification::class;
    }

    private function currentTenantId(): ?int
    {
        $tenantId = $this->currentTenant->currentTenantId();

        return $tenantId !== null && ctype_digit($tenantId) ? (int) $tenantId : null;
    }
}
