<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Jobs;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Invoices\InvoiceIssuanceStatus;
use FountainTrade\Billing\Invoices\InvoiceRequest;
use FountainTrade\Billing\Invoices\PlatformInvoiceIssuer;
use FountainTrade\Billing\Invoices\PlatformInvoiceRecorder;
use FountainTrade\Billing\Invoices\TaxTreatment;
use FountainTrade\Billing\Models\Invoice;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Psr\Log\LoggerInterface;
use Throwable;

final class RequestPlatformInvoice implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $invoiceId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 600];
    }

    public function uniqueId(): string
    {
        return (string) $this->invoiceId;
    }

    public function handle(PlatformInvoiceIssuer $issuer, LoggerInterface $logger, FeatureFlags $features): void
    {
        if (! $features->active(PlatformInvoiceRecorder::FLAG, FeatureContext::platform())) {
            return;
        }

        $invoice = Invoice::withoutTenantScope()->find($this->invoiceId);

        if (! $invoice instanceof Invoice || $invoice->status !== Invoice::RECORDED || ! $invoice->livemode || $invoice->review_reason !== null) {
            return;
        }

        $subscription = Subscription::withoutTenantScope()->find($invoice->subscription_id);

        try {
            $issuance = $issuer->request(new InvoiceRequest(
                operationKey: $invoice->invoice_request_key,
                tenantId: $invoice->tenant_id,
                planSlug: $subscription instanceof Subscription ? $subscription->plan_slug : '',
                currency: $invoice->currency,
                netMinor: $invoice->net_minor,
                taxMinor: $invoice->tax_minor,
                grossMinor: $invoice->gross_minor,
                taxTreatment: TaxTreatment::from($invoice->tax_treatment),
                taxRateBasisPoints: $invoice->tax_rate_basis_points,
                periodStart: $invoice->period_start === null ? null : CarbonImmutable::instance($invoice->period_start),
                periodEnd: $invoice->period_end === null ? null : CarbonImmutable::instance($invoice->period_end),
                paidAt: $invoice->paid_at === null ? null : CarbonImmutable::instance($invoice->paid_at),
            ));
        } catch (Throwable $exception) {
            $logger->error('billing.invoice.request_failed', ['invoice' => $invoice->public_id, 'error' => $exception::class]);
            $invoice->forceFill(['status' => Invoice::UNCERTAIN])->save();

            return;
        }

        $invoice->forceFill([
            'status' => match ($issuance->status) {
                InvoiceIssuanceStatus::Manual => Invoice::MANUAL,
                InvoiceIssuanceStatus::Drafted => Invoice::DRAFTED,
                InvoiceIssuanceStatus::Issued => Invoice::ISSUED,
                InvoiceIssuanceStatus::Uncertain => Invoice::UNCERTAIN,
                InvoiceIssuanceStatus::Failed => Invoice::FAILED,
            },
            'invoicing_invoice_id' => $issuance->invoicingInvoiceId ?? $invoice->invoicing_invoice_id,
        ])->save();
    }
}
