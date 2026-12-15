<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Console;

use FountainTrade\Customers\Services\CustomerTaxDuplicates;
use Illuminate\Console\Command;

final class ReportCustomerTaxDuplicates extends Command
{
    public const string NAME = 'ft:customers:report-tax-duplicates';

    protected $signature = self::NAME.' {--tenant= : Only this tenant id}';

    protected $description = 'List the customers that share a tax number inside a tenant (ids only, no personal data)';

    public function handle(CustomerTaxDuplicates $duplicates): int
    {
        $tenant = $this->option('tenant');
        $groups = $duplicates->groups(is_string($tenant) && ctype_digit($tenant) ? (int) $tenant : null);

        if ($groups === []) {
            $this->info('No duplicated customer tax numbers.');

            return self::SUCCESS;
        }

        $this->table(
            ['Tenant', 'Customers', 'Customer ids'],
            array_map(
                static fn (array $group): array => [$group['tenant_id'], $group['customers'], implode(', ', $group['ids'])],
                $groups,
            ),
        );

        $this->warn(sprintf('%d tax number(s) are shared by several customers.', count($groups)));

        return self::SUCCESS;
    }
}
