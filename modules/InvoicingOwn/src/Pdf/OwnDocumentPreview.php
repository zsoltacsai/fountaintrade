<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Pdf;

use FountainTrade\Core\Contracts\Tenancy\TenantInvoiceProfileDirectory;
use FountainTrade\Invoicing\Contracts\Country\DocumentDraft;
use FountainTrade\Invoicing\Contracts\InvoiceDirectory;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Branding\BrandingManager;
use FountainTrade\InvoicingOwn\Documents\IssueOwnDocument;
use FountainTrade\InvoicingOwn\Documents\OwnDocumentPayload;

final readonly class OwnDocumentPreview
{
    public function __construct(
        private InvoiceDirectory $invoices,
        private TenantInvoiceProfileDirectory $sellerProfiles,
        private OwnInvoicerActivation $activation,
        private BrandingManager $branding,
        private DocumentHtml $html,
        private PdfRenderer $renderer,
    ) {}

    /**
     * @throws OwnPreviewRefused
     * @throws PdfRenderFailed
     */
    public function render(int $invoiceId): string
    {
        $invoice = $this->invoices->find($invoiceId) ?? throw OwnPreviewRefused::because('invoice_not_found');

        if ($invoice->status !== InvoiceStatus::Draft || $invoice->type !== InvoiceType::Normal) {
            throw OwnPreviewRefused::because('not_a_draft');
        }

        if (count($invoice->lines) > IssueOwnDocument::MAX_LINES) {
            throw OwnPreviewRefused::because('too_many_lines');
        }

        $profile = $this->activation->sellerProfile() ?? throw OwnPreviewRefused::because('no_country_profile');
        $tenantProfile = $this->sellerProfiles->current();
        $seller = $invoice->seller ?? ($tenantProfile === null ? throw OwnPreviewRefused::because('missing_seller_profile') : InvoiceSellerSnapshot::fromTenantProfile($tenantProfile));

        $draft = DocumentDraft::fromInvoice($invoice, $seller);
        $branding = $this->branding->current();
        $payload = OwnDocumentPayload::body($draft, $profile, $branding, $draft->appearance ?? $branding->defaultAppearance);

        return $this->renderer->render(new PdfRenderRequest(
            $this->html->render($payload, true),
            $this->html->title($payload, true),
            now()->toImmutable(),
            $this->html->pageLabel($payload),
        ));
    }
}
