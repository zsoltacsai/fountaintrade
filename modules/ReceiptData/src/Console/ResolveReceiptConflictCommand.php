<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionBlocked;
use FountainTrade\ReceiptData\Services\NavEndpointNotAllowed;
use FountainTrade\ReceiptData\Services\ReceiptConflictResolver;
use Illuminate\Console\Command;

final class ResolveReceiptConflictCommand extends Command
{
    public const string NAME = 'ft:receipt-data:resolve-conflict';

    protected $signature = self::NAME.'
        {tenant : Tenant id}
        {date : Applicable day (Y-m-d, Europe/Budapest)}
        {--nav-id= : Close the day as accepted with this NAV receipt id after checking it with NAV by hand}';

    protected $description = 'Resolve a conflicting NAV eNyugta submission: re-check it with NAV, or close it with a NAV receipt id (audited)';

    public function handle(ManagesTenantContext $tenants, ReceiptConflictResolver $resolver): int
    {
        $argument = $this->argument('tenant');
        $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->argument('date'), 'Europe/Budapest');

        if (! is_string($argument) || preg_match('/\A[1-9][0-9]{0,17}\z/', $argument) !== 1 || ! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== (string) $this->argument('date')) {
            $this->error('The tenant must be a positive whole id and the date must be formatted as Y-m-d.');

            return self::INVALID;
        }

        $tenantId = (int) $argument;

        $navId = $this->option('nav-id');

        try {
            $result = $tenants->runAs($tenantId, static fn (): string => $resolver->resolve($date, is_string($navId) && $navId !== '' ? $navId : null));
        } catch (NavEndpointNotAllowed $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (ReceiptSubmissionBlocked $blocked) {
            $this->error('The receipt data module is not available for this tenant: '.implode(', ', $blocked->requirements));

            return self::FAILURE;
        }

        $this->line($result);

        return in_array($result, [ReceiptConflictResolver::SUBMITTED, ReceiptConflictResolver::REQUEUED], true) ? self::SUCCESS : self::FAILURE;
    }
}
