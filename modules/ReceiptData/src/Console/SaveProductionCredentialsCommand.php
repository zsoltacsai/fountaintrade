<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Console;

use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\ReceiptData\Services\ReceiptDataCredentials;
use Illuminate\Console\Command;

final class SaveProductionCredentialsCommand extends Command
{
    public const string NAME = 'ft:receipt-data:production-credentials';

    protected $signature = 'ft:receipt-data:production-credentials {tenant : Tenant id}';

    protected $description = 'Store the NAV eNyugta production technical user of a tenant (separate from the sandbox credentials)';

    public function handle(ManagesTenantContext $tenants, ReceiptDataCredentials $credentials): int
    {
        $tenantId = (int) $this->argument('tenant');

        if ($tenantId <= 0 || ! $this->input->isInteractive()) {
            $this->error('A positive tenant id and an interactive terminal are required; secrets are never taken from arguments.');

            return self::INVALID;
        }

        $values = [];

        foreach (NavTechnicalUserCredentials::FIELDS as $field) {
            $values[$field] = $field === 'tax_number'
                ? (string) $this->ask($field)
                : (string) $this->secret($field);
        }

        $tenants->runAs($tenantId, static fn () => $credentials->saveProduction($values));
        $this->info('The production credentials were stored. They are used only after the production endpoint is explicitly enabled.');

        return self::SUCCESS;
    }
}
