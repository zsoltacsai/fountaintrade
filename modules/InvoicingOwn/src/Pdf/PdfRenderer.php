<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Pdf;

interface PdfRenderer
{
    public function name(): string;

    public function version(): string;

    /**
     * @throws PdfRenderFailed
     */
    public function render(PdfRenderRequest $request): string;
}
