<?php

declare(strict_types=1);

namespace App\Preflight\Sections;

use App\Preflight\CheckResult;
use App\Preflight\CheckStatus;
use App\Preflight\PreflightSection;
use FountainTrade\InvoicingOwn\Contracts\IssuanceDeadlineHealth;

final readonly class InvoicingOwnSection implements PreflightSection
{
    public function __construct(private IssuanceDeadlineHealth $health) {}

    public function name(): string
    {
        return 'invoicing-own';
    }

    public function results(): array
    {
        $report = $this->health->report();

        return [
            CheckResult::when(
                $report->invalidThreshold === null,
                'invoicing-own-deadlines',
                'The own invoicer reporting deadline thresholds are valid.',
                sprintf('The invoicing-own.deadlines configuration is invalid (%s): the deadline check does not run and no invoice is blocked on time.', (string) $report->invalidThreshold),
            ),
            CheckResult::when(
                $report->blockedTenants === 0,
                'invoicing-own-blocked',
                'No tenant is blocked from issuing invoices.',
                sprintf('%d tenant(s) cannot issue new invoices because their tax authority reports are overdue.', $report->blockedTenants),
                CheckStatus::Warn,
            ),
        ];
    }
}
