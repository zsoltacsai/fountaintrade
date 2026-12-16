<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Services;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\InvoicingBillingo\Models\BillingoPartnerMapping;
use FountainTrade\InvoicingBillingo\Models\BillingoTenantSetting;
use FountainTrade\InvoicingBillingo\Models\BillingoVatMapping;
use InvalidArgumentException;
use RuntimeException;

final readonly class BillingoTenantMappingDirectory
{
    public function __construct(
        private TenantContext $tenantContext,
        private BillingoBuyerFingerprint $buyerFingerprint,
    ) {}

    public function settings(): ?BillingoTenantSetting
    {
        $this->requireTenant();

        return BillingoTenantSetting::query()->first();
    }

    public function installationId(): string
    {
        $installation = config('invoicing-billingo.installation_id');

        return is_string($installation) ? trim($installation) : '';
    }

    public function vendorReference(InvoiceData $invoice): string
    {
        $installation = $this->installationId();

        return hash('sha256', 'invoice-issue:'.($installation === '' ? '' : $installation.':').$invoice->id);
    }

    public function legacyVendorReference(InvoiceData $invoice): string
    {
        return hash('sha256', 'invoice-issue:'.$invoice->id);
    }

    public function vendorIdForInvoice(InvoiceData $invoice): string
    {
        return $this->vendorIdFor($invoice->tenantId, $this->vendorReference($invoice));
    }

    public function legacyVendorIdForInvoice(InvoiceData $invoice): string
    {
        return $this->vendorIdFor($invoice->tenantId, $this->legacyVendorReference($invoice));
    }

    public function vendorIdFor(int $tenantId, string $operationKey): string
    {
        if ($tenantId < 1) {
            throw new InvalidArgumentException('Invalid invoice tenant ID.');
        }

        if (preg_match('/^[A-Za-z0-9._:-]{16,128}$/D', $operationKey) !== 1) {
            throw new InvalidArgumentException('Invalid invoice operation key.');
        }

        return substr(hash('sha256', $tenantId."\0".$operationKey), 0, 32);
    }

    public function saveSettings(string $invoiceBlockId, string $sellerBankAccountId): BillingoTenantSetting
    {
        $this->requireTenant();
        $this->assertProviderId($invoiceBlockId);
        $this->assertProviderId($sellerBankAccountId);

        $setting = BillingoTenantSetting::query()->firstOrNew();
        $setting->invoice_block_id = $invoiceBlockId;
        $setting->seller_bank_account_id = $sellerBankAccountId;
        $setting->seller_verification_fingerprint = null;
        $setting->seller_verified_at = null;
        $setting->save();

        return $setting;
    }

    public function markSellerVerified(string $fingerprint): BillingoTenantSetting
    {
        $this->requireTenant();

        if (preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1) {
            throw new InvalidArgumentException('Invalid Billingo verification fingerprint.');
        }

        $setting = BillingoTenantSetting::query()->firstOrFail();
        $setting->seller_verification_fingerprint = $fingerprint;
        $setting->seller_verified_at = now();
        $setting->save();

        return $setting;
    }

    public function mapBuyer(InvoiceData $invoice, string $partnerId): BillingoPartnerMapping
    {
        $this->assertInvoiceTenant($invoice);
        $this->assertProviderId($partnerId);
        $fingerprint = $this->buyerFingerprint->forInvoice($invoice);
        $mapping = BillingoPartnerMapping::query()->firstOrNew(['buyer_fingerprint' => $fingerprint]);
        $mapping->partner_id = $partnerId;
        $mapping->save();

        return $mapping;
    }

    public function partnerIdFor(InvoiceData $invoice): ?string
    {
        $this->assertInvoiceTenant($invoice);
        $fingerprint = $this->buyerFingerprint->forInvoice($invoice);
        $partnerId = BillingoPartnerMapping::query()
            ->where('buyer_fingerprint', $fingerprint)
            ->value('partner_id');

        return is_string($partnerId) ? $partnerId : null;
    }

    public function deleteBuyer(InvoiceData $invoice): bool
    {
        $this->assertInvoiceTenant($invoice);
        $fingerprint = $this->buyerFingerprint->forInvoice($invoice);

        return BillingoPartnerMapping::query()->where('buyer_fingerprint', $fingerprint)->delete() > 0;
    }

    public function mapVatRate(string $vatRateCode, int $rateBasisPoints, string $billingoVatCode): BillingoVatMapping
    {
        $this->requireTenant();
        $vatRateCode = strtoupper(trim($vatRateCode));
        $billingoVatCode = trim($billingoVatCode);

        if (preg_match('/^[A-Z0-9._-]{1,64}$/D', $vatRateCode) !== 1) {
            throw new InvalidArgumentException('Invalid canonical VAT rate code.');
        }

        if ($rateBasisPoints < 0 || $rateBasisPoints > 10000) {
            throw new InvalidArgumentException('Invalid VAT rate basis points.');
        }

        if (preg_match('/^[A-Za-z0-9._%-]{1,64}$/D', $billingoVatCode) !== 1 || ! BillingoVatCodeRules::isKnown($billingoVatCode)) {
            throw new InvalidArgumentException('Invalid Billingo VAT code.');
        }

        if (! BillingoVatCodeRules::matches($billingoVatCode, $rateBasisPoints)) {
            throw new InvalidArgumentException('The Billingo VAT code contradicts the VAT rate.');
        }

        $mapping = BillingoVatMapping::query()->firstOrNew(['vat_rate_code' => $vatRateCode]);
        $mapping->rate_basis_points = $rateBasisPoints;
        $mapping->billingo_vat_code = $billingoVatCode;
        $mapping->save();

        return $mapping;
    }

    public function vatCodeFor(string $vatRateCode, int $rateBasisPoints): ?string
    {
        $this->requireTenant();
        $vatRateCode = strtoupper(trim($vatRateCode));

        if ($rateBasisPoints < 0 || $rateBasisPoints > 10000 || preg_match('/^[A-Z0-9._-]{1,64}$/D', $vatRateCode) !== 1) {
            return null;
        }

        $mapping = BillingoVatMapping::query()
            ->where('vat_rate_code', $vatRateCode)
            ->where('rate_basis_points', $rateBasisPoints)
            ->first();

        return $mapping?->billingo_vat_code;
    }

    /** @return list<BillingoVatMapping> */
    public function vatMappings(): array
    {
        $this->requireTenant();

        /** @var list<BillingoVatMapping> $mappings */
        $mappings = BillingoVatMapping::query()->orderBy('vat_rate_code')->get()->all();

        return $mappings;
    }

    public function deleteVatMapping(string $vatRateCode): bool
    {
        $this->requireTenant();

        return BillingoVatMapping::query()->where('vat_rate_code', strtoupper(trim($vatRateCode)))->delete() > 0;
    }

    private function requireTenant(): string
    {
        $tenantId = $this->tenantContext->currentTenantId();

        if ($tenantId === null || $tenantId === '') {
            throw new RuntimeException('Tenant context is required for Billingo mappings.');
        }

        return $tenantId;
    }

    private function assertInvoiceTenant(InvoiceData $invoice): void
    {
        if ($this->requireTenant() !== (string) $invoice->tenantId) {
            throw new RuntimeException('Invoice tenant does not match Billingo mapping context.');
        }
    }

    private function assertProviderId(string $id): void
    {
        if (
            preg_match('/^[1-9][0-9]{0,18}$/D', $id) !== 1
            || filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
        ) {
            throw new InvalidArgumentException('Invalid Billingo provider ID.');
        }
    }
}
