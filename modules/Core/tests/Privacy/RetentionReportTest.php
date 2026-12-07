<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Privacy;

use FountainTrade\Core\Contracts\Privacy\RetentionAction;
use FountainTrade\Core\Contracts\Privacy\RetentionBasis;
use FountainTrade\Core\Contracts\Privacy\RetentionPeriodKind;
use FountainTrade\Core\Contracts\Privacy\RetentionRule;
use FountainTrade\Core\Contracts\Privacy\RetentionRuleSource;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

final class RetentionReportTest extends TestCase
{
    public function test_the_report_lists_every_rule_and_the_accounting_period(): void
    {
        $this->assertSame(0, Artisan::call('ft:retention:report'));

        $output = Artisan::output();

        $this->assertStringContainsString('invoicing.invoices', $output);
        $this->assertStringContainsString('core.audit_logs', $output);
        $this->assertStringContainsString('Accounting retention for HU: 8 years.', $output);
        $this->assertStringContainsString('retained (accounting)', $output);
    }

    public function test_the_json_report_carries_the_status_of_each_rule(): void
    {
        $this->assertSame(0, Artisan::call('ft:retention:report', ['--json' => true]));

        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $statuses = array_column($report['rules'], 'status', 'id');

        $this->assertSame('HU', $report['country']);
        $this->assertSame(8, $report['accounting_retention_years']);
        $this->assertTrue($report['accounting_retention_verified']);
        $this->assertSame('enforced', $statuses['core.audit_logs']);
        $this->assertSame('framework', $statuses['core.sessions']);
        $this->assertSame('retained (accounting)', $statuses['invoicing.invoices']);
        $this->assertSame('on request', $statuses['customers.customers']);
    }

    public function test_strict_mode_fails_on_a_gap(): void
    {
        $this->app->bind('test.retention.gap', fn (): RetentionRuleSource => $this->gapSource());
        $this->app->tag(['test.retention.gap'], RetentionRuleSource::TAG);

        $this->assertSame(1, Artisan::call('ft:retention:report', ['--strict' => true]));
        $this->assertStringContainsString('Gap: extra.gap', Artisan::output());
    }

    public function test_a_rule_pointing_to_an_unknown_command_is_reported_as_missing(): void
    {
        $this->app->bind('test.retention.missing', fn (): RetentionRuleSource => $this->gapSource('ft:does-not-exist'));
        $this->app->tag(['test.retention.missing'], RetentionRuleSource::TAG);

        Artisan::call('ft:retention:report', ['--json' => true]);

        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('missing command', array_column($report['rules'], 'status', 'id')['extra.gap']);
    }

    public function test_the_accounting_period_follows_the_requested_country(): void
    {
        Artisan::call('ft:retention:report', ['--country' => 'GB', '--json' => true]);

        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(6, $report['accounting_retention_years']);
        $this->assertFalse($report['accounting_retention_verified']);
    }

    public function test_an_invalid_country_is_rejected(): void
    {
        $this->assertSame(2, Artisan::call('ft:retention:report', ['--country' => 'Hungary']));
    }

    private function gapSource(?string $command = null): RetentionRuleSource
    {
        return new class($command) implements RetentionRuleSource
        {
            public function __construct(private readonly ?string $command) {}

            public function rules(): array
            {
                return [new RetentionRule(
                    id: 'extra.gap',
                    module: 'extra',
                    data: 'Extra data',
                    periodKind: RetentionPeriodKind::Days,
                    days: 10,
                    basis: RetentionBasis::Contract,
                    action: RetentionAction::Delete,
                    accountingException: false,
                    enforcedBy: $this->command,
                )];
            }
        };
    }
}
