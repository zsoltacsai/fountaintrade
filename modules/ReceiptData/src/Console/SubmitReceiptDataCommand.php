<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\ReceiptData\Contracts\ReceiptDataPreviewUnavailable;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionBlocked;
use FountainTrade\ReceiptData\Services\BuildReceiptDataReport;
use FountainTrade\ReceiptData\Services\NavEndpointNotAllowed;
use FountainTrade\ReceiptData\Services\NavReceiptEndpoint;
use FountainTrade\ReceiptData\Services\ReceiptSubmissionRunner;
use FountainTrade\ReceiptData\Services\ReceiptSubmissionService;
use Illuminate\Console\Command;

final class SubmitReceiptDataCommand extends Command
{
    public const string NAME = 'ft:receipt-data:submit';

    protected $signature = 'ft:receipt-data:submit
        {tenant : Tenant id}
        {date : Applicable day (Y-m-d, Europe/Budapest)}
        {--dry-run : Build and print the report without storing or sending anything}
        {--open-day : Allow the current, not yet closed day (sandbox trial only)}';

    protected $description = 'Build the daily NAV eNyugta data report for a tenant and submit it to the NAV sandbox';

    public function handle(
        ManagesTenantContext $tenants,
        BuildReceiptDataReport $reports,
        ReceiptSubmissionService $submissions,
        ReceiptSubmissionRunner $runner,
        FeatureFlags $features,
    ): int {
        $tenantId = (int) $this->argument('tenant');
        $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->argument('date'), 'Europe/Budapest');

        if ($tenantId <= 0 || ! $date instanceof CarbonImmutable) {
            $this->error('The tenant must be a positive id and the date must be formatted as Y-m-d.');

            return self::INVALID;
        }

        return (int) $tenants->runAs($tenantId, function () use ($date, $reports, $submissions, $runner, $features): int {
            if (! $features->active(ReceiptSubmissionRunner::FEATURE)) {
                $this->error('The '.ReceiptSubmissionRunner::FEATURE.' feature is not enabled for this tenant.');

                return self::FAILURE;
            }

            try {
                $this->line('Endpoint: '.NavReceiptEndpoint::url('', NavReceiptEndpoint::environment()));

                if ($this->option('dry-run')) {
                    $report = $reports->forDate($date, (bool) $this->option('open-day'));
                    $this->line((string) json_encode($report->toPayload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

                    return self::SUCCESS;
                }

                $submission = $submissions->submitAsSystem($date, (bool) $this->option('open-day'));
            } catch (ReceiptSubmissionBlocked $blocked) {
                $this->error('Blocked: '.implode(', ', $blocked->requirements));

                return self::FAILURE;
            } catch (ReceiptDataPreviewUnavailable $unavailable) {
                $this->error($unavailable->getMessage());

                return self::FAILURE;
            } catch (NavEndpointNotAllowed $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }

            $runner->run($submission->id);
            $current = $submissions->find($submission->id) ?? $submission;
            $this->line(sprintf(
                'Submission #%d for %s: %s (attempts: %d%s%s)',
                $current->id,
                $current->applicableDate->toDateString(),
                $current->status->value,
                $current->attempts,
                $current->navReceiptId === null ? '' : ', NAV id: '.$current->navReceiptId,
                $current->errorCode === null ? '' : ', code: '.$current->errorCode,
            ));

            return self::SUCCESS;
        });
    }
}
