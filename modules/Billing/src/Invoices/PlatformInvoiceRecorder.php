<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Invoices;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Events\SubscriptionLifecycleEvent;
use FountainTrade\Billing\Jobs\RequestPlatformInvoice;
use FountainTrade\Billing\Models\Invoice;
use FountainTrade\Billing\Models\Subscription;
use FountainTrade\Billing\Payments\PaymentProvider;
use FountainTrade\Billing\Payments\ProviderInvoiceState;
use FountainTrade\Billing\Payments\ProviderSubscriptionState;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\CompanyType;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfileDirectory;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final readonly class PlatformInvoiceRecorder
{
    public const string FLAG = 'billing.platform-invoicing';

    public function __construct(
        private TaxTreatmentResolver $resolver,
        private ManagesTenantContext $tenants,
        private TenantDirectory $directory,
        private TenantInvoiceProfileDirectory $profiles,
        private FeatureFlags $features,
        private Dispatcher $events,
    ) {}

    public function recordPaid(Subscription $subscription, PaymentProvider $provider, ProviderSubscriptionState $state, ?string $reviewReason = null): int
    {
        if (! $this->features->active(self::FLAG, FeatureContext::platform())) {
            return 0;
        }

        $recorded = 0;

        foreach ($provider->paidInvoices($state->ref) as $paid) {
            if ($paid->livemode !== $state->livemode || $this->isNothingToInvoice($paid)) {
                continue;
            }

            if ($this->record($subscription, $provider->name(), $state, $paid, $reviewReason)) {
                $recorded++;
            }
        }

        return $recorded;
    }

    private function isNothingToInvoice(ProviderInvoiceState $paid): bool
    {
        return $paid->grossMinor < 0 || ($paid->grossMinor === 0 && ($paid->totalMinor === null || $paid->totalMinor <= 0));
    }

    private function record(Subscription $subscription, string $provider, ProviderSubscriptionState $state, ProviderInvoiceState $paid, ?string $forcedReason): bool
    {
        $key = 'billing:'.$provider.':'.$paid->ref.':subscription_invoice';

        $exists = $this->tenants->runAs($subscription->tenant_id, static fn (): bool => Invoice::query()->where('invoice_request_key', $key)->exists());

        if ($exists) {
            return false;
        }

        $profile = $this->tenants->runAs($subscription->tenant_id, fn () => $this->profiles->current());
        $knownCountry = $profile->countryCode ?? $this->directory->find($subscription->tenant_id)?->summary->countryCode;
        $country = $knownCountry ?? 'HU';
        $vatId = $profile?->euVatNumber;
        $decision = $this->resolver->resolve($country, $profile?->companyType === CompanyType::Company, $vatId, null);

        if ($knownCountry === null) {
            $decision = $decision->withReview('country_unknown');
        }

        $split = $decision->split($paid->grossMinor);
        $isCycleCharge = in_array($paid->reason, ['subscription_create', 'subscription_cycle'], true);
        $mismatch = $paid->taxMinor !== $split['tax']
            || ($paid->totalMinor !== null && $paid->totalMinor !== $paid->grossMinor)
            || ($isCycleCharge && $state->amountMinor !== null && $state->amountMinor !== $paid->grossMinor);
        $reviewReason = $forcedReason
            ?? $decision->reviewReason
            ?? ($paid->grossMinor === 0 ? 'zero_paid_nonzero_total' : null)
            ?? ($mismatch ? 'amount_mismatch' : null);

        try {
            $invoice = $this->tenants->runAs($subscription->tenant_id, fn (): Invoice => $this->create($subscription, $provider, $paid, $decision, $split, $key, $mismatch, $reviewReason));
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        $this->audit($subscription, $invoice);

        if ($invoice->status === Invoice::RECORDED && $invoice->review_reason === null) {
            RequestPlatformInvoice::dispatch($invoice->id);
        }

        return true;
    }

    /**
     * @param  array{net: int, tax: int}  $split
     */
    private function create(Subscription $subscription, string $provider, ProviderInvoiceState $paid, TaxDecision $decision, array $split, string $key, bool $mismatch, ?string $reviewReason): Invoice
    {
        $invoice = new Invoice([
            'public_id' => strtolower((string) Str::ulid()),
            'subscription_id' => $subscription->id,
            'provider' => $provider,
            'provider_invoice_id' => $paid->ref,
            'livemode' => $paid->livemode,
            'period_start' => $paid->periodStart === null ? null : Carbon::instance($paid->periodStart),
            'period_end' => $paid->periodEnd === null ? null : Carbon::instance($paid->periodEnd),
            'currency' => strtoupper($paid->currency),
            'net_minor' => $split['net'],
            'tax_minor' => $split['tax'],
            'gross_minor' => $paid->grossMinor,
            'tax_treatment' => $decision->treatment->value,
            'tax_rate_basis_points' => $decision->rateBasisPoints,
            'customer_country' => $decision->customerCountry,
            'customer_vat_id' => $decision->customerVatId,
            'vies_ref' => $decision->viesRef,
            'status' => match (true) {
                ! $paid->livemode => Invoice::TEST,
                $reviewReason !== null => Invoice::REVIEW,
                default => Invoice::RECORDED,
            },
            'paid_at' => $paid->paidAt === null ? null : Carbon::instance($paid->paidAt),
            'invoice_request_key' => $key,
            'amount_mismatch' => $mismatch,
            'review_reason' => $reviewReason,
        ]);
        $invoice->save();

        return $invoice;
    }

    private function audit(Subscription $subscription, Invoice $invoice): void
    {
        $this->events->dispatch(new SubscriptionLifecycleEvent(
            action: 'billing.invoice.recorded',
            tenantId: $subscription->tenant_id,
            subscriptionId: $subscription->public_id,
            previousStatus: $subscription->status->value,
            status: $subscription->status->value,
            source: 'provider:'.$invoice->provider,
            actorId: null,
            reason: $invoice->review_reason ?? ($invoice->amount_mismatch ? 'amount_mismatch' : null),
            occurredAt: CarbonImmutable::now(),
            details: [
                'invoice_id' => $invoice->public_id,
                'currency' => $invoice->currency,
                'gross_minor' => $invoice->gross_minor,
                'tax_treatment' => $invoice->tax_treatment,
                'livemode' => $invoice->livemode,
                'status' => $invoice->status,
            ],
            subjectType: 'billing_invoice',
            subjectId: $invoice->public_id,
        ));
    }
}
