<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Contracts\Privacy\PrivacyRegimes;
use FountainTrade\Core\Contracts\Privacy\RetentionPeriodKind;
use FountainTrade\Core\Contracts\Privacy\RetentionPolicy;
use FountainTrade\Core\Contracts\Privacy\RetentionRule;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class ReportRetention extends Command
{
    public const string NAME = 'ft:retention:report';

    public const string STATUS_ENFORCED = 'enforced';

    public const string STATUS_FRAMEWORK = 'framework';

    public const string STATUS_MISSING_COMMAND = 'missing command';

    public const string STATUS_RETAINED = 'retained (accounting)';

    public const string STATUS_ON_REQUEST = 'on request';

    public const string STATUS_GAP = 'gap';

    protected $signature = 'ft:retention:report
        {--country=HU : Country whose accounting retention period is shown}
        {--json : Print the report as JSON}
        {--strict : Fail when a time-based rule has no cleanup}';

    protected $description = 'List the retention rules of every personal data category and the gaps in their enforcement';

    public function handle(RetentionPolicy $policy, PrivacyRegimes $regimes): int
    {
        $country = is_string($this->option('country')) ? $this->option('country') : 'HU';

        try {
            $regime = $regimes->forCountry($country);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::INVALID;
        }

        $accounting = $regime->accountingRetentionYears;
        $rows = array_map(fn (RetentionRule $rule): array => $this->row($rule, $accounting), $policy->rules());
        $gaps = array_values(array_filter($rows, static fn (array $row): bool => in_array($row['status'], [self::STATUS_GAP, self::STATUS_MISSING_COMMAND], true)));

        if ($this->option('json') === true) {
            $this->line((string) json_encode([
                'country' => $regime->countryCode,
                'accounting_retention_years' => $accounting,
                'accounting_retention_verified' => $regime->accountingRetentionVerified,
                'rules' => $rows,
                'gaps' => array_column($gaps, 'id'),
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->table(
                ['Rule', 'Module', 'Data', 'Period', 'Basis', 'Action', 'Accounting', 'Enforced by', 'Status'],
                array_map(static fn (array $row): array => [
                    $row['id'], $row['module'], $row['data'], $row['period'], $row['basis'], $row['action'],
                    $row['accounting'] ? 'yes' : 'no', $row['enforced_by'] ?? '-', $row['status'],
                ], $rows),
            );
            $this->line(sprintf(
                'Accounting retention for %s: %d years%s.',
                $regime->countryCode,
                $accounting,
                $regime->accountingRetentionVerified ? '' : ' (not yet confirmed by an accountant)',
            ));

            foreach ($gaps as $gap) {
                $this->warn(sprintf('Gap: %s (%s) has no working cleanup.', $gap['id'], $gap['period']));
            }
        }

        return $gaps !== [] && $this->option('strict') === true ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(RetentionRule $rule, int $accountingYears): array
    {
        return [
            'id' => $rule->id,
            'module' => $rule->module,
            'data' => $rule->data,
            'period' => $this->period($rule, $accountingYears),
            'basis' => $rule->basis->value,
            'action' => $rule->action->value,
            'accounting' => $rule->accountingException,
            'enforced_by' => $rule->enforcedBy,
            'status' => $this->status($rule),
            'note' => $rule->note,
        ];
    }

    private function period(RetentionRule $rule, int $accountingYears): string
    {
        return match ($rule->periodKind) {
            RetentionPeriodKind::Days => $rule->days !== null && $rule->days > 0 ? $rule->days.' days' : 'disabled',
            RetentionPeriodKind::Accounting => $accountingYears.' years',
            RetentionPeriodKind::AccountLifetime => 'while the account exists',
            RetentionPeriodKind::Framework => 'framework lifetime',
        };
    }

    private function status(RetentionRule $rule): string
    {
        if ($rule->accountingException) {
            return self::STATUS_RETAINED;
        }

        if ($rule->periodKind === RetentionPeriodKind::AccountLifetime) {
            return self::STATUS_ON_REQUEST;
        }

        if ($rule->enforcedBy === null) {
            return self::STATUS_GAP;
        }

        if ($rule->enforcedBy === 'framework') {
            return self::STATUS_FRAMEWORK;
        }

        return array_key_exists($rule->enforcedBy, $this->getApplication()?->all() ?? []) ? self::STATUS_ENFORCED : self::STATUS_MISSING_COMMAND;
    }
}
