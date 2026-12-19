<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Notifications;

use Carbon\CarbonImmutable;
use Closure;
use FountainTrade\Core\Contracts\I18n\LocaleResolver;
use FountainTrade\Core\Contracts\Notifications\NotificationCenter;
use FountainTrade\Core\Contracts\Tenancy\TenantOwners;
use Illuminate\Database\DatabaseManager;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class NoticeSender
{
    public function __construct(
        private NotificationCenter $notifications,
        private TenantOwners $owners,
        private LocaleResolver $locales,
        private DatabaseManager $database,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param  array<string, string|Closure(string): string>  $replace
     */
    public function send(int $tenantId, string $kind, array $replace = []): void
    {
        try {
            $fallback = $this->locales->forTenant((string) $tenantId);

            foreach ($this->owners->of($tenantId) as $owner) {
                $notification = new BillingNotice($kind, $replace);
                $locale = $owner->preferredLocale() ?? $fallback;

                $this->notifications->send($owner, $locale === null ? $notification : $notification->locale($locale), $tenantId);
            }
        } catch (Throwable $exception) {
            $this->logger->error('billing.notice_failed', ['tenant_id' => $tenantId, 'kind' => $kind, 'error' => $exception::class]);
        }
    }

    /**
     * @param  array<string, string|Closure(string): string>  $replace
     */
    public function sendOnce(int $tenantId, int $subscriptionId, string $noticeKey, string $kind, array $replace = []): bool
    {
        $inserted = $this->database->table('billing_notice_logs')->insertOrIgnore([
            'subscription_id' => $subscriptionId,
            'notice_key' => $noticeKey,
            'sent_at' => CarbonImmutable::now(),
        ]);

        if ($inserted === 0) {
            return false;
        }

        $this->send($tenantId, $kind, $replace);

        return true;
    }
}
