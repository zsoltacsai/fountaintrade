<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Privacy;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\RetentionAction;
use FountainTrade\Core\Contracts\Privacy\RetentionBasis;
use FountainTrade\Core\Contracts\Privacy\RetentionPeriodKind;
use FountainTrade\Core\Contracts\Privacy\RetentionPolicy;
use FountainTrade\Core\Contracts\Privacy\RetentionRule;
use FountainTrade\Core\Contracts\Privacy\RetentionRuleSource;
use Illuminate\Support\Facades\Artisan;
use LogicException;
use Tests\TestCase;

final class RetentionPolicyTest extends TestCase
{
    public function test_every_registered_rule_is_complete_and_unique(): void
    {
        $rules = $this->policy()->rules();
        $ids = array_map(static fn (RetentionRule $rule): string => $rule->id, $rules);

        $this->assertNotEmpty($rules);
        $this->assertSame($ids, array_values(array_unique($ids)));

        foreach ($rules as $rule) {
            $this->assertNotSame('', $rule->module, $rule->id);
            $this->assertNotSame('', $rule->data, $rule->id);
        }
    }

    public function test_the_rules_cover_the_data_of_every_module_that_stores_personal_data(): void
    {
        $modules = array_unique(array_map(static fn (RetentionRule $rule): string => $rule->module, $this->policy()->rules()));

        foreach (['Core', 'Customers', 'Invoicing', 'Pos', 'Cash', 'Purchasing', 'Inventory', 'Import', 'Billing', 'ReceiptData'] as $module) {
            $this->assertContains($module, $modules);
        }
    }

    public function test_accounting_data_is_never_cleaned_automatically(): void
    {
        $accounting = array_filter($this->policy()->rules(), static fn (RetentionRule $rule): bool => $rule->accountingException);

        $this->assertNotEmpty($accounting);

        foreach ($accounting as $rule) {
            $this->assertSame(RetentionPeriodKind::Accounting, $rule->periodKind, $rule->id);
            $this->assertNull($rule->enforcedBy, $rule->id);
            $this->assertSame(RetentionBasis::LegalObligation, $rule->basis, $rule->id);
        }
    }

    public function test_the_time_based_rules_have_a_positive_window_and_an_existing_cleanup(): void
    {
        $commands = array_keys(Artisan::all());

        foreach ($this->policy()->rules() as $rule) {
            if ($rule->periodKind === RetentionPeriodKind::Days) {
                $this->assertGreaterThan(0, $rule->days, $rule->id);
            }

            if ($rule->enforcedBy !== null && $rule->enforcedBy !== 'framework') {
                $this->assertContains($rule->enforcedBy, $commands, $rule->id);
            }
        }
    }

    public function test_the_window_follows_the_configuration(): void
    {
        config(['core_retention.notification_read_days' => 30, 'core_audit.retention_days' => 400]);

        $this->assertSame(30, $this->policy()->rule('core.notifications')?->days);
        $this->assertSame(400, $this->policy()->rule('core.audit_logs')?->days);
    }

    public function test_the_unread_notification_window_is_its_own_rule_counted_from_the_creation(): void
    {
        config(['core_retention.notification_read_days' => 30, 'core_retention.notification_unread_days' => 200]);
        $created = CarbonImmutable::parse('2026-01-15 10:00:00');

        $this->assertSame(200, $this->policy()->rule('core.notifications_unread')?->days);
        $this->assertEquals($created->addDays(200), $this->policy()->earliestDeletion('core.notifications_unread', $created, 'HU'));
        $this->assertEquals($created->addDays(30), $this->policy()->earliestDeletion('core.notifications', $created, 'HU'));
        $this->assertSame(
            $this->policy()->rule('core.notifications')?->enforcedBy,
            $this->policy()->rule('core.notifications_unread')?->enforcedBy,
        );
    }

    public function test_a_disabled_notification_window_has_no_deletion_date(): void
    {
        config(['core_retention.notification_unread_days' => 0]);

        $this->assertNull($this->policy()->earliestDeletion('core.notifications_unread', CarbonImmutable::now(), 'HU'));
    }

    public function test_months_are_converted_to_days(): void
    {
        config(['billing.claim_retention_months' => 2]);

        $this->assertSame(60, $this->policy()->rule('billing.trial_claims')?->days);
    }

    public function test_the_accounting_period_follows_the_country_of_the_workspace(): void
    {
        $recorded = CarbonImmutable::parse('2026-01-15 10:00:00');

        $this->assertEquals($recorded->addYears(8), $this->policy()->earliestDeletion('invoicing.invoices', $recorded, 'HU'));
        $this->assertEquals($recorded->addYears(6), $this->policy()->earliestDeletion('invoicing.invoices', $recorded, 'GB'));
    }

    public function test_an_accounting_record_may_not_be_deleted_before_the_period_ends(): void
    {
        $recorded = CarbonImmutable::parse('2026-01-15 10:00:00');

        $this->assertFalse($this->policy()->mayDelete('invoicing.invoices', $recorded, 'HU', $recorded->addYears(8)->subSecond()));
        $this->assertTrue($this->policy()->mayDelete('invoicing.invoices', $recorded, 'HU', $recorded->addYears(8)));
    }

    public function test_a_time_based_record_may_be_deleted_after_its_window(): void
    {
        $recorded = CarbonImmutable::parse('2026-01-15 10:00:00');

        $this->assertFalse($this->policy()->mayDelete('core.invitations', $recorded, 'HU', $recorded->addDays(29)));
        $this->assertTrue($this->policy()->mayDelete('core.invitations', $recorded, 'HU', $recorded->addDays(30)));
    }

    public function test_rules_without_a_time_window_have_no_deletion_date(): void
    {
        $recorded = CarbonImmutable::now();

        $this->assertNull($this->policy()->earliestDeletion('customers.customers', $recorded, 'HU'));
        $this->assertNull($this->policy()->earliestDeletion('core.sessions', $recorded, 'HU'));
        $this->assertNull($this->policy()->earliestDeletion('does.not.exist', $recorded, 'HU'));
        $this->assertFalse($this->policy()->mayDelete('does.not.exist', $recorded->subYears(50), 'HU'));
    }

    public function test_a_disabled_window_never_expires(): void
    {
        config(['core_retention.invitation_grace_days' => 0]);

        $this->assertNull($this->policy()->earliestDeletion('core.invitations', CarbonImmutable::now(), 'HU'));
    }

    public function test_a_module_can_contribute_rules_through_the_tag(): void
    {
        $this->app->bind('test.retention.source', fn (): RetentionRuleSource => $this->source(['extra.rule']));
        $this->app->tag(['test.retention.source'], RetentionRuleSource::TAG);

        $this->assertSame('extra', $this->policy()->rule('extra.rule')?->module);
    }

    public function test_a_duplicate_rule_id_is_rejected(): void
    {
        $this->app->bind('test.retention.duplicate', fn (): RetentionRuleSource => $this->source(['core.audit_logs']));
        $this->app->tag(['test.retention.duplicate'], RetentionRuleSource::TAG);

        $this->expectException(LogicException::class);

        $this->policy()->rules();
    }

    private function policy(): RetentionPolicy
    {
        return $this->app->make(RetentionPolicy::class);
    }

    /**
     * @param  list<string>  $ids
     */
    private function source(array $ids): RetentionRuleSource
    {
        return new class($ids) implements RetentionRuleSource
        {
            /**
             * @param  list<string>  $ids
             */
            public function __construct(private readonly array $ids) {}

            public function rules(): array
            {
                return array_map(static fn (string $id): RetentionRule => new RetentionRule(
                    id: $id,
                    module: 'extra',
                    data: 'Extra data',
                    periodKind: RetentionPeriodKind::Days,
                    days: 10,
                    basis: RetentionBasis::Contract,
                    action: RetentionAction::Delete,
                    accountingException: false,
                    enforcedBy: null,
                ), $this->ids);
            }
        };
    }
}
