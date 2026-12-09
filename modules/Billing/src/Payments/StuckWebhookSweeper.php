<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Payments;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Models\WebhookEvent;
use Illuminate\Support\Carbon;

final readonly class StuckWebhookSweeper
{
    public const int STUCK_AFTER_MINUTES = 15;

    public const int BATCH = 100;

    public function __construct(private WebhookReceiver $receiver) {}

    public function sweep(CarbonImmutable $now): int
    {
        $ids = WebhookEvent::query()
            ->where('status', WebhookEvent::RECEIVED)
            ->where('received_at', '<', Carbon::instance($now->subMinutes(self::STUCK_AFTER_MINUTES)))
            ->orderBy('id')
            ->limit(self::BATCH)
            ->pluck('id');

        foreach ($ids as $id) {
            $this->receiver->dispatch((int) $id);
        }

        return $ids->count();
    }
}
