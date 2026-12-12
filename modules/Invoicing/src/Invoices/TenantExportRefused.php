<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use RuntimeException;

final class TenantExportRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct(match ($reason) {
            ErasedTenantExportWindow::NOT_ERASED => 'The workspace has no carried-out deletion: only the invoice PDFs of an erased workspace can be exported in the export window.',
            ErasedTenantExportWindow::WINDOW_ELAPSED => 'The export window of the erased workspace has elapsed: its invoice PDFs are no longer kept.',
            ErasedTenantExportWindow::PLATFORM_TENANT => 'The workspace is the platform tenant: its invoice PDFs are kept for the retention years and are not exported here.',
            default => 'The invoice retention settings are invalid ('.$reason.'): nothing is exported.',
        });
    }
}
