<?php

declare(strict_types=1);

namespace FountainTrade\Core\Listeners;

use App\Models\User;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Core\Events\TenantCreated;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Notifications\TenantWelcomeNotification;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class SendTenantWelcomeNotification
{
    public function __construct(
        private NotificationCenter $notifications,
        private LoggerInterface $logger,
    ) {}

    public function handle(TenantCreated $event): void
    {
        try {
            $owner = User::query()->find($event->userId);
            $tenant = Tenant::query()->find($event->tenantId);

            if (! $owner instanceof User || ! $tenant instanceof Tenant) {
                return;
            }

            $this->notifications->send($owner, new TenantWelcomeNotification($tenant->name), $event->tenantId);
        } catch (Throwable $exception) {
            $this->logger->error('notifications.tenant_welcome_failed', [
                'tenant_id' => $event->tenantId,
                'error' => $exception::class,
            ]);
        }
    }
}
