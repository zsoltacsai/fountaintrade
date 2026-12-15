<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests\Fakes;

use FountainTrade\InvoicingOwn\Pdf\DompdfRenderer;
use FountainTrade\InvoicingOwn\Pdf\PdfRenderer;
use FountainTrade\InvoicingOwn\Pdf\PdfRenderFailed;
use FountainTrade\InvoicingOwn\Pdf\PdfRenderRequest;

final class SpyPdfRenderer implements PdfRenderer
{
    public int $renders = 0;

    public function __construct(
        private readonly PdfRenderer $inner = new DompdfRenderer,
        private readonly bool $failing = false,
        private readonly ?string $versionOverride = null,
        private readonly int $delayMicroseconds = 0,
    ) {}

    public function name(): string
    {
        return $this->inner->name();
    }

    public function version(): string
    {
        return $this->versionOverride ?? $this->inner->version();
    }

    public function render(PdfRenderRequest $request): string
    {
        $this->renders++;

        if ($this->delayMicroseconds > 0) {
            usleep($this->delayMicroseconds);
        }

        if ($this->failing) {
            throw PdfRenderFailed::because('forced_failure');
        }

        return $this->inner->render($request);
    }
}
