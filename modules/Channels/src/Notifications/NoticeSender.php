<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Notifications;

use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Core\Contracts\Tenancy\TenantOwners;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class NoticeSender
{
    public function __construct(
        private NotificationCenter $notifications,
        private TenantOwners $owners,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param  array<string, string>  $replace
     */
    public function send(int $tenantId, int $connectionId, string $kind, array $replace = []): bool
    {
        try {
            foreach ($this->owners->of($tenantId) as $owner) {
                $this->notifications->send($owner, new ChannelsNotice($kind, $connectionId, $replace), $tenantId);
            }
        } catch (Throwable $exception) {
            $this->logger->error('channels.notice_failed', ['tenant_id' => $tenantId, 'kind' => $kind, 'error' => $exception::class]);

            return false;
        }

        return true;
    }
}
