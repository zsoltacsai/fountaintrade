<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Console;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionStatus;
use FountainTrade\ReceiptData\Models\ReceiptSubmission;
use FountainTrade\ReceiptData\Services\ReceiptDataGate;
use FountainTrade\ReceiptData\Services\ReceiptSubmissionVerifier;
use Illuminate\Console\Command;
use Psr\Log\LoggerInterface;
use Throwable;

final class VerifySubmittedReceiptDaysCommand extends Command
{
    public const string NAME = 'ft:receipt-data:verify-submitted-days';

    public const int DEFAULT_DAYS = 60;

    protected $signature = 'ft:receipt-data:verify-submitted-days {--days=60 : How many closed days back to compare}';

    protected $description = 'Compare the data NAV accepted for a day with the current POS data and flag the days that need a correction';

    public function handle(ManagesTenantContext $tenants, ReceiptSubmissionVerifier $verifier, ReceiptDataGate $gate, LoggerInterface $logger): int
    {
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT);

        if ($days === false || $days < 1 || $days > 366) {
            $this->error('The --days option must be an integer between 1 and 366.');

            return self::INVALID;
        }

        $today = CarbonImmutable::now('Europe/Budapest')->startOfDay();
        $counts = [ReceiptSubmissionVerifier::DRIFTED => 0, ReceiptSubmissionVerifier::RECOVERED => 0, ReceiptSubmissionVerifier::UNVERIFIABLE => 0];
        $failed = 0;

        $tenants->forEachTenant(function (string $tenantId) use ($verifier, $gate, $logger, $today, $days, &$counts, &$failed): void {
            if (! $gate->enabled()) {
                return;
            }

            ReceiptSubmission::query()
                ->whereIn('status', [ReceiptSubmissionStatus::Submitted->value, ReceiptSubmissionStatus::NeedsCorrection->value])
                ->where('applicable_date', '<', $today->toDateString())
                ->where('applicable_date', '>=', $today->subDays($days)->toDateString())
                ->orderBy('applicable_date')
                ->each(function (ReceiptSubmission $submission) use ($verifier, $logger, $tenantId, &$counts, &$failed): void {
                    try {
                        $result = $verifier->verify($submission);
                    } catch (Throwable $exception) {
                        $failed++;
                        $logger->error('receipt_data.verification_failed', ['tenant_id' => $tenantId, 'submission_id' => $submission->id, 'error' => $exception::class]);

                        return;
                    }

                    if (isset($counts[$result])) {
                        $counts[$result]++;
                    }
                });
        });

        $this->info(sprintf(
            'Flagged %d day(s) for correction, %d recovered, %d not verifiable, %d failed.',
            $counts[ReceiptSubmissionVerifier::DRIFTED],
            $counts[ReceiptSubmissionVerifier::RECOVERED],
            $counts[ReceiptSubmissionVerifier::UNVERIFIABLE],
            $failed,
        ));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
