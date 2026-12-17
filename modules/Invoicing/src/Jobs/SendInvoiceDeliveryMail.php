<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Jobs;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Mail\MailSuppressions;
use FountainTrade\Core\Contracts\Mail\TrackedMailSender;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Queue\QueueName;
use FountainTrade\Core\Contracts\Tenancy\TenantAware;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Invoicing\Delivery\DeliveryStatus;
use FountainTrade\Invoicing\Delivery\InvoiceDeliveries;
use FountainTrade\Invoicing\Delivery\InvoiceDeliveryMail;
use FountainTrade\Invoicing\Invoices\InvoicePdfArchive;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Models\InvoiceDelivery;
use FountainTrade\Invoicing\Models\InvoiceDeliveryEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class SendInvoiceDeliveryMail implements ShouldQueue, TenantAware
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public const string REFERENCE_PREFIX = 'invd-';

    public int $tries = 3;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(
        public readonly int $tenantId,
        public readonly int $deliveryId,
    ) {
        $this->onQueue(QueueName::Mail->value);
    }

    public function tenantId(): int
    {
        return $this->tenantId;
    }

    public static function referenceFor(int $deliveryId): string
    {
        return self::REFERENCE_PREFIX.$deliveryId;
    }

    public function failed(Throwable $exception): void
    {
        $this->markFailed('send_failed', $exception::class);
    }

    public function handle(
        TrackedMailSender $sender,
        InvoicePdfArchive $archive,
        TenantDirectory $tenants,
        MailSuppressions $suppressions,
        AuditLog $audit,
    ): void {
        $delivery = InvoiceDelivery::query()->find($this->deliveryId);

        if ($delivery === null || $delivery->tenant_id !== $this->tenantId || $delivery->status !== DeliveryStatus::Queued) {
            return;
        }

        $invoice = Invoice::query()->find($delivery->invoice_id);
        $recipient = $delivery->recipient;

        if ($invoice === null || $recipient === null) {
            $this->markFailed('recipient_unavailable');

            return;
        }

        if ($suppressions->isSuppressed($recipient)) {
            $this->markFailed('suppressed');

            return;
        }

        $pdf = $archive->contents($invoice);

        if ($pdf === null) {
            $this->markFailed('pdf_missing');

            return;
        }

        $detail = $tenants->find($this->tenantId);
        $issuer = InvoiceDeliveries::singleLine($detail->summary->name ?? '');
        $locale = in_array($delivery->locale, ['hu', 'en'], true) ? $delivery->locale : 'hu';
        $mailable = new InvoiceDeliveryMail(
            mailSubject: $delivery->subject,
            issuerName: $issuer,
            invoiceNumber: (string) $invoice->invoice_number,
            amount: Money::ofMinor($invoice->gross_total, $invoice->currency_code)->format($locale),
            dueDate: $invoice->due_date?->format('Y-m-d'),
            note: $delivery->message,
            mailLocale: $locale,
            messageId: $this->messageId($delivery),
            pdf: $pdf,
            replyToAddress: $detail?->contactEmail,
        );
        $mailable->to($recipient);

        $receipt = $sender->send($mailable, self::referenceFor($delivery->id));
        $now = CarbonImmutable::now();

        $updated = InvoiceDelivery::query()
            ->whereKey($delivery->id)
            ->where('status', DeliveryStatus::Queued->value)
            ->update([
                'status' => DeliveryStatus::Sent->value,
                'tracking' => $receipt->tracking->value,
                'provider_message_id' => $receipt->providerMessageId,
                'sent_at' => $now,
            ]);

        if ($updated === 0) {
            InvoiceDelivery::query()->whereKey($delivery->id)->whereNull('tracking')->update([
                'tracking' => $receipt->tracking->value,
                'provider_message_id' => $receipt->providerMessageId,
                'sent_at' => $now,
            ]);
        }

        InvoiceDeliveryEvent::query()->create([
            'delivery_id' => $delivery->id,
            'type' => DeliveryStatus::Sent->value,
            'occurred_at' => $now,
            'created_at' => $now,
        ]);

        $audit->record(new AuditEntry(
            action: 'invoicing.invoice.sent',
            tenantId: $this->tenantId,
            actorId: $delivery->actor_id,
            subjectType: 'invoicing_invoice',
            subjectId: $invoice->id,
            context: [
                'delivery_id' => $delivery->id,
                'recipient_hash' => $delivery->recipient_hash,
                'tracking' => $receipt->tracking->value,
            ],
            occurredAt: $now,
        ));
    }

    private function messageId(InvoiceDelivery $delivery): string
    {
        $from = (string) config('mail.from.address');
        $domain = str_contains($from, '@') ? substr($from, strrpos($from, '@') + 1) : 'localhost';

        return self::REFERENCE_PREFIX.$delivery->id.'.'.$this->tenantId.'@'.$domain;
    }

    private function markFailed(string $code, ?string $exceptionClass = null): void
    {
        InvoiceDelivery::forTenant($this->tenantId, function () use ($code, $exceptionClass): void {
            $now = CarbonImmutable::now();

            $updated = InvoiceDelivery::query()
                ->whereKey($this->deliveryId)
                ->where('status', DeliveryStatus::Queued->value)
                ->update(['status' => DeliveryStatus::Failed->value, 'failure_code' => $code, 'failed_at' => $now]);

            if ($updated === 0) {
                return;
            }

            $invoiceId = InvoiceDelivery::query()->whereKey($this->deliveryId)->value('invoice_id');

            InvoiceDeliveryEvent::query()->create([
                'delivery_id' => $this->deliveryId,
                'type' => DeliveryStatus::Failed->value,
                'detail' => $code,
                'occurred_at' => $now,
                'created_at' => $now,
            ]);

            app(AuditLog::class)->record(new AuditEntry(
                action: 'invoicing.invoice.delivery_failed',
                tenantId: $this->tenantId,
                subjectType: 'invoicing_invoice',
                subjectId: is_numeric($invoiceId) ? (int) $invoiceId : null,
                context: ['delivery_id' => $this->deliveryId, 'failure_code' => $code],
                occurredAt: $now,
            ));

            Log::warning('invoicing.delivery_failed', [
                'tenant_id' => $this->tenantId,
                'delivery_id' => $this->deliveryId,
                'failure' => $exceptionClass ?? $code,
            ]);
        });
    }
}
