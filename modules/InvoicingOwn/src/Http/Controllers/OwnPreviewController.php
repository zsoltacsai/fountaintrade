<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Http\Controllers;

use FountainTrade\InvoicingOwn\Pdf\OwnDocumentPreview;
use FountainTrade\InvoicingOwn\Pdf\OwnPreviewRefused;
use FountainTrade\InvoicingOwn\Pdf\PdfRenderFailed;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class OwnPreviewController
{
    public function __construct(private OwnDocumentPreview $preview) {}

    public function show(int $invoice): Response
    {
        Gate::authorize('invoicing.invoices.view');

        try {
            $bytes = $this->preview->render($invoice);
        } catch (OwnPreviewRefused $refused) {
            abort_if($refused->reason === 'invoice_not_found', 404);

            throw ValidationException::withMessages(['invoice' => match ($refused->reason) {
                'too_many_lines' => __('invoicing-own::own.preview.errors.too_many_lines'),
                'no_country_profile' => __('invoicing-own::own.preview.errors.no_country_profile'),
                'missing_seller_profile' => __('invoicing-own::own.preview.errors.missing_seller_profile'),
                default => __('invoicing-own::own.preview.errors.not_a_draft'),
            }]);
        } catch (PdfRenderFailed) {
            abort(503);
        }

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="draft-preview.pdf"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
