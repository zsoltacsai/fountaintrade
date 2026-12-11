<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Console;

use FountainTrade\Billing\Invoices\PlatformInvoiceRecorder;
use FountainTrade\Billing\Jobs\RequestPlatformInvoice;
use FountainTrade\Billing\Models\Invoice;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use Illuminate\Console\Command;

final class RedispatchInvoices extends Command
{
    public const string NAME = 'ft:billing:invoices:redispatch';

    protected $signature = self::NAME;

    protected $description = 'Queue the issuing request again for live platform invoices that were recorded but not requested yet.';

    public function handle(FeatureFlags $features): int
    {
        if (! $features->active(PlatformInvoiceRecorder::FLAG, FeatureContext::platform())) {
            $this->components->warn('The billing.platform-invoicing flag is off; nothing was queued.');

            return self::SUCCESS;
        }

        $queued = 0;

        Invoice::withoutTenantScope()
            ->where('status', Invoice::RECORDED)
            ->where('livemode', true)
            ->whereNull('review_reason')
            ->orderBy('id')
            ->each(static function (Invoice $invoice) use (&$queued): void {
                RequestPlatformInvoice::dispatch($invoice->id);
                $queued++;
            });

        $this->components->info($queued.' invoice request(s) queued.');

        return self::SUCCESS;
    }
}
