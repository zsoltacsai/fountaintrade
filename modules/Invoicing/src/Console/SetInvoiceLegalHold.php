<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Invoicing\Models\Invoice;
use Illuminate\Console\Command;

final class SetInvoiceLegalHold extends Command
{
    public const string NAME = 'ft:invoicing:legal-hold';

    protected $signature = 'ft:invoicing:legal-hold
        {invoice : The invoice identifier}
        {--release : Release the legal hold instead of setting it}
        {--reason= : Short reason recorded in the audit log}';

    protected $description = 'Set or release the legal hold that keeps the stored PDF of an invoice from being deleted';

    public function handle(AuditLog $audit): int
    {
        $invoice = Invoice::withoutTenantScope()->find((int) $this->argument('invoice'));

        if ($invoice === null) {
            $this->error('Invoice not found.');

            return self::FAILURE;
        }

        $release = $this->option('release') === true;

        if (! $release && $invoice->pdf_deleted_at !== null) {
            $this->error('The PDF of this invoice has already been deleted.');

            return self::FAILURE;
        }

        Invoice::withoutTenantScope()->whereKey($invoice->id)->update(['legal_hold_at' => $release ? null : CarbonImmutable::now()->toDateTimeString()]);
        $audit->record(new AuditEntry(
            action: $release ? 'invoicing.invoice.legal_hold_released' : 'invoicing.invoice.legal_hold_set',
            tenantId: $invoice->tenant_id,
            actorType: 'system',
            subjectType: 'invoicing_invoice',
            subjectId: $invoice->id,
            context: array_filter(['reason' => $this->option('reason') === null ? null : mb_substr((string) $this->option('reason'), 0, 255)]),
        ));
        $this->info($release ? 'Legal hold released.' : 'Legal hold set.');

        return self::SUCCESS;
    }
}
