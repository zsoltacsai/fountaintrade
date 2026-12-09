<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Jobs;

use FountainTrade\Billing\Models\WebhookEvent;
use FountainTrade\Billing\Payments\WebhookEventProcessor;
use FountainTrade\Billing\Payments\WebhookProcessingFailed;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

final class ProcessBillingWebhookEvent implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $webhookEventId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 600, 1800, 7200];
    }

    public function uniqueId(): string
    {
        return (string) $this->webhookEventId;
    }

    public function handle(WebhookEventProcessor $processor): void
    {
        $processor->process($this->webhookEventId);
    }

    public function failed(Throwable $exception): void
    {
        WebhookEvent::query()->whereKey($this->webhookEventId)->where('status', WebhookEvent::RECEIVED)->update([
            'status' => WebhookEvent::FAILED,
            'error_code' => $exception instanceof WebhookProcessingFailed ? $exception->reason : class_basename($exception),
        ]);
    }
}
