<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Profile;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TaxpayerLookup;
use FountainTrade\Core\Contracts\Tenancy\TaxpayerLookupStatus;
use FountainTrade\Invoicing\Contracts\BuyerTaxpayerStatus;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;

final readonly class HungarianIssuanceAdvisor
{
    public const int LATE_ISSUE_DAYS = 8;

    public function __construct(
        private FeatureFlags $features,
        private TaxpayerLookup $lookup,
    ) {}

    /**
     * @return list<ProfileWarning>
     */
    public function warnings(DocumentDraft $draft): array
    {
        if (! $this->features->active(HungarianInvoiceProfile::FLAG, new FeatureContext($draft->tenantId))) {
            return [];
        }

        return [...$this->lateIssueWarnings($draft), ...$this->taxpayerWarnings($draft)];
    }

    /**
     * @return list<ProfileWarning>
     */
    private function lateIssueWarnings(DocumentDraft $draft): array
    {
        $fulfillment = $draft->fulfillmentDate;
        $issued = $draft->invoiceDate;

        if (! $fulfillment instanceof CarbonImmutable || ! $issued instanceof CarbonImmutable) {
            return [];
        }

        $limit = $fulfillment->startOfDay()->addDays(self::LATE_ISSUE_DAYS);

        return $issued->startOfDay()->greaterThan($limit) ? [new ProfileWarning('invoice_date', 'issued_after_eight_days')] : [];
    }

    /**
     * @return list<ProfileWarning>
     */
    private function taxpayerWarnings(DocumentDraft $draft): array
    {
        $taxNumber = $draft->buyer->taxNumber;

        if ($draft->buyer->taxpayerStatus !== BuyerTaxpayerStatus::DomesticTaxpayer || $taxNumber === null || HungarianTaxNumber::failure($taxNumber) !== null) {
            return [];
        }

        $normalized = (string) HungarianTaxNumber::normalize($taxNumber);

        return match ($this->lookup->lookup($normalized)->status) {
            TaxpayerLookupStatus::NotFound => [new ProfileWarning('buyer.tax_number', 'taxpayer_not_found')],
            TaxpayerLookupStatus::Unavailable => [new ProfileWarning('buyer.tax_number', 'taxpayer_lookup_unavailable')],
            default => [],
        };
    }
}
