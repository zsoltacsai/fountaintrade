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
use FountainTrade\Invoicing\Delivery\DeliveryFailures;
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
use Illuminate\Support\Str;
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
        $failures = app(DeliveryFailures::class);
        $unconfirmed = InvoiceDelivery::withoutTenantScope()
            ->whereKey($this->deliveryId)
            ->where('tenant_id', $this->tenantId)
            ->where('status', DeliveryStatus::Sending->value)
            ->exists();

        $failures->fail($this->tenantId, $this->deliveryId, $unconfirmed ? DeliveryFailures::SEND_UNCONFIRMED : 'send_failed', $exception::class);
    }

    public function handle(
        TrackedMailSender $sender,
        InvoicePdfArchive $archive,
        TenantDirectory $tenants,
        MailSuppressions $suppressions,
        DeliveryFailures $failures,
        AuditLog $audit,
    ): void {
        $delivery = InvoiceDelivery::query()
            ->where('tenant_id', $this->tenantId)
            ->find($this->deliveryId);

        if ($delivery === null || $delivery->status !== DeliveryStatus::Queued) {
            return;
        }

        $invoice = Invoice::query()->where('tenant_id', $this->tenantId)->find($delivery->invoice_id);
        $recipient = $delivery->recipient;

        if ($invoice === null || $recipient === null) {
            $failures->fail($this->tenantId, $delivery->id, 'recipient_unavailable');

            return;
        }

        if ($suppressions->isSuppressed($recipient)) {
            $failures->fail($this->tenantId, $delivery->id, 'suppressed');

            return;
        }

        $pdf = $archive->contents($invoice);

        if ($pdf === null) {
            $failures->fail($this->tenantId, $delivery->id, 'pdf_missing');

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

        $token = (string) Str::uuid();

        if (! $this->claim($delivery->id, $token)) {
            return;
        }

        try {
            $receipt = $sender->send($mailable, self::referenceFor($delivery->id));
        } catch (Throwable $exception) {
            $failures->fail($this->tenantId, $delivery->id, DeliveryFailures::SEND_UNCONFIRMED, $exception::class);

            return;
        }

        $now = CarbonImmutable::now();

        InvoiceDelivery::query()
            ->whereKey($delivery->id)
            ->where('tenant_id', $this->tenantId)
            ->where('attempt_token', $token)
            ->whereIn('status', [DeliveryStatus::Sending->value, DeliveryStatus::Failed->value])
            ->update([
                'status' => DeliveryStatus::Sent->value,
                'tracking' => $receipt->tracking->value,
                'provider_message_id' => $receipt->providerMessageId,
                'sent_at' => $now,
                'failure_code' => null,
                'failed_at' => null,
            ]);

        InvoiceDelivery::query()->whereKey($delivery->id)->where('attempt_token', $token)->whereNull('tracking')->update([
            'tracking' => $receipt->tracking->value,
            'sent_at' => $now,
        ]);

        if ($receipt->providerMessageId !== null) {
            InvoiceDelivery::query()->whereKey($delivery->id)->where('attempt_token', $token)->whereNull('provider_message_id')->update([
                'provider_message_id' => $receipt->providerMessageId,
            ]);
        }

        InvoiceDeliveryEvent::record($delivery->id, DeliveryStatus::Sent->value, $now, discriminator: $token);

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

    private function claim(int $deliveryId, string $token): bool
    {
        return InvoiceDelivery::query()
            ->whereKey($deliveryId)
            ->where('tenant_id', $this->tenantId)
            ->where('status', DeliveryStatus::Queued->value)
            ->update([
                'status' => DeliveryStatus::Sending->value,
                'attempt_token' => $token,
                'claimed_at' => CarbonImmutable::now(),
            ]) === 1;
    }

    private function messageId(InvoiceDelivery $delivery): string
    {
        $from = (string) config('mail.from.address');
        $domain = str_contains($from, '@') ? substr($from, strrpos($from, '@') + 1) : 'localhost';

        return self::REFERENCE_PREFIX.$delivery->id.'.'.$this->tenantId.'@'.$domain;
    }
}
