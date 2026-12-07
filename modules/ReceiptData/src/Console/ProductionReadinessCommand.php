<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Console;

use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\ReceiptData\Contracts\NavEnvironment;
use FountainTrade\ReceiptData\Services\NavReceiptEndpoint;
use FountainTrade\ReceiptData\Services\PosCashRounding;
use FountainTrade\ReceiptData\Services\ReceiptDataCredentials;
use FountainTrade\ReceiptData\Services\ReceiptSubmissionRunner;
use Illuminate\Console\Command;

final class ProductionReadinessCommand extends Command
{
    public const string NAME = 'ft:receipt-data:production-readiness';

    protected $signature = 'ft:receipt-data:production-readiness {tenant : Tenant id}';

    protected $description = 'Report whether a tenant meets the technical preconditions of the NAV eNyugta production submission (no NAV call)';

    public function handle(ManagesTenantContext $tenants, FeatureFlags $features, ReceiptDataCredentials $credentials): int
    {
        $tenantId = (int) $this->argument('tenant');

        if ($tenantId <= 0) {
            $this->error('The tenant must be a positive id.');

            return self::INVALID;
        }

        $checks = $tenants->runAs($tenantId, static fn (): array => [
            'pos_cash_rounding' => PosCashRounding::confirmed(),
            'production_credentials' => $credentials->for(NavEnvironment::Production)?->configured() === true,
            'submission_flag' => $features->active(ReceiptSubmissionRunner::FEATURE),
            'production_switch' => config('receipt-data.production_enabled') === true,
            'production_flag' => $features->active(NavReceiptEndpoint::PRODUCTION_FEATURE),
        ]);

        foreach ($checks as $name => $ok) {
            $this->line(sprintf('%s: %s', $name, $ok ? 'OK' : 'MISSING'));
        }

        $preconditions = $checks['pos_cash_rounding'] && $checks['production_credentials'] && $checks['submission_flag'];
        $this->line($preconditions
            ? 'The preconditions are met; the production switch and flag are separate owner decisions.'
            : 'NOT READY: do not enable the production switch or flag.');

        if ($checks['production_flag'] && ! $checks['production_switch']) {
            $this->warn('The production flag is on but the production switch is off: nothing is sent and submissions stay sandbox. Enable RECEIPT_DATA_PRODUCTION_ENABLED first, then the flag.');
        }

        return $preconditions ? self::SUCCESS : self::FAILURE;
    }
}
