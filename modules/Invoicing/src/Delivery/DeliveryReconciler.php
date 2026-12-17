<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Delivery;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Jobs\SendInvoiceDeliveryMail;
use FountainTrade\Invoicing\Models\InvoiceDelivery;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class DeliveryReconciler
{
    private const int CHUNK_SIZE = 500;

    public function __construct(private DeliveryFailures $failures, private LoggerInterface $logger) {}

    /**
     * @return array{redispatched: int, unconfirmed: int, expired: int}
     */
    public function reconcile(CarbonImmutable $now, int $redispatchAfterMinutes, int $sendingAfterMinutes, int $expireAfterHours, bool $dryRun = false): array
    {
        $redispatched = 0;
        $unconfirmed = 0;
        $expired = 0;

        $expireBefore = $now->subHours($expireAfterHours);

        foreach ($this->rows(DeliveryStatus::Queued, 'queued_at', $expireBefore) as $row) {
            $expired += $dryRun || $this->failures->fail($row->tenant_id, $row->id, DeliveryFailures::DISPATCH_EXPIRED) ? 1 : 0;
        }

        foreach ($this->rows(DeliveryStatus::Sending, 'claimed_at', $now->subMinutes($sendingAfterMinutes)) as $row) {
            $unconfirmed += $dryRun || $this->failures->fail($row->tenant_id, $row->id, DeliveryFailures::SEND_UNCONFIRMED) ? 1 : 0;
        }

        foreach ($this->rows(DeliveryStatus::Queued, 'queued_at', $now->subMinutes($redispatchAfterMinutes)) as $row) {
            if ($row->queued_at < $expireBefore) {
                continue;
            }

            if ($dryRun) {
                $redispatched++;

                continue;
            }

            try {
                SendInvoiceDeliveryMail::dispatch($row->tenant_id, $row->id);
                $redispatched++;
            } catch (Throwable $exception) {
                $this->logger->error('invoicing.delivery_redispatch_failed', ['delivery_id' => $row->id, 'error' => $exception::class]);
            }
        }

        return ['redispatched' => $redispatched, 'unconfirmed' => $unconfirmed, 'expired' => $expired];
    }

    /**
     * @return list<InvoiceDelivery>
     */
    private function rows(DeliveryStatus $status, string $column, CarbonImmutable $before): array
    {
        return array_values(InvoiceDelivery::withoutTenantScope()
            ->where('status', $status->value)
            ->where($column, '<', $before)
            ->orderBy('id')
            ->limit(self::CHUNK_SIZE)
            ->get()
            ->all());
    }
}
