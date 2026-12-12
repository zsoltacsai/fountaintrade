<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Invoices\TenantExportRefused;
use FountainTrade\Invoicing\Invoices\TenantInvoiceExport;
use Illuminate\Console\Command;

final class ExportTenantInvoicePdfs extends Command
{
    public const string NAME = 'ft:invoicing:export-tenant-pdfs';

    protected $signature = 'ft:invoicing:export-tenant-pdfs {tenant : The id of the erased workspace}';

    protected $description = 'Pack the stored invoice PDFs of a workspace into one archive (with a manifest) on the export disk, for the export window after the erasure';

    public function handle(TenantInvoiceExport $export): int
    {
        $tenantId = (string) $this->argument('tenant');

        if (preg_match('/^[1-9][0-9]{0,17}$/', $tenantId) !== 1) {
            $this->error('The workspace id must be a positive whole number.');

            return self::FAILURE;
        }

        try {
            $result = $export->build((int) $tenantId, CarbonImmutable::now());
        } catch (TenantExportRefused $refused) {
            $this->error($refused->getMessage());

            return self::FAILURE;
        }

        if ($result['included'] === 0) {
            $this->error(sprintf('No stored invoice PDF could be exported (%d skipped).', $result['skipped']));

            return self::FAILURE;
        }

        $this->info(sprintf('Exported %d invoice PDFs (%d skipped) to %s on the disk "%s".', $result['included'], $result['skipped'], $result['path'], $export->disk()));

        return $result['skipped'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
