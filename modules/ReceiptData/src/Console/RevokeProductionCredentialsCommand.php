<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Console;

use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\ReceiptData\Services\ReceiptDataCredentials;
use Illuminate\Console\Command;

final class RevokeProductionCredentialsCommand extends Command
{
    public const string NAME = 'ft:receipt-data:revoke-production-credentials';

    protected $signature = self::NAME.' {tenant : Tenant id} {--force : Do not ask for confirmation}';

    protected $description = 'Delete the NAV eNyugta production technical user of a tenant (audited)';

    public function handle(ManagesTenantContext $tenants, ReceiptDataCredentials $credentials): int
    {
        $argument = $this->argument('tenant');

        if (! is_string($argument) || preg_match('/\A[1-9][0-9]{0,17}\z/', $argument) !== 1) {
            $this->error('A positive whole tenant id is required.');

            return self::INVALID;
        }

        $tenantId = (int) $argument;

        if (! $this->option('force') && ! $this->confirm('Delete the production NAV credentials of this tenant?')) {
            return self::FAILURE;
        }

        $revoked = $tenants->runAs($tenantId, static fn (): bool => $credentials->revokeProduction());

        if (! $revoked) {
            $this->warn('The tenant has no stored production credentials.');

            return self::SUCCESS;
        }

        $this->info('The production credentials were deleted.');

        return self::SUCCESS;
    }
}
