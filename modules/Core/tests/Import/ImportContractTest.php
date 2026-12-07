<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Import;

use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Import\ImportAction;
use FountainTrade\Core\Contracts\Import\ImportChange;
use FountainTrade\Core\Contracts\Import\ImportContext;
use FountainTrade\Core\Contracts\Import\ImportIssue;
use FountainTrade\Core\Contracts\Import\ImportMode;
use FountainTrade\Core\Contracts\Import\ImportOutcome;
use FountainTrade\Core\Contracts\Import\ImportPlan;
use FountainTrade\Core\Contracts\Import\ImportRecord;
use FountainTrade\Core\Contracts\Import\ImportRevertGuard;
use FountainTrade\Core\Contracts\Import\ImportRevertGuards;
use FountainTrade\Core\Contracts\Import\ImportSeverity;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Core\Contracts\Import\RevertOutcome;
use FountainTrade\Core\Contracts\Import\RevertResult;
use Illuminate\Container\Container;
use InvalidArgumentException;
use Tests\TestCase;

final class ImportContractTest extends TestCase
{
    public function test_issues_serialize_without_values_and_distinguish_errors_from_warnings(): void
    {
        $error = new ImportIssue('invalid_value', 'email');
        $warning = new ImportIssue('formula_like_value', 'name', ImportSeverity::Warning);

        $this->assertTrue($error->isError());
        $this->assertFalse($warning->isError());
        $this->assertSame(['code' => 'invalid_value', 'field' => 'email', 'severity' => 'error'], $error->toArray());
        $this->assertSame(['code' => 'formula_like_value', 'field' => 'name', 'severity' => 'warning'], $warning->toArray());
    }

    public function test_a_plan_has_errors_only_for_error_severity_issues(): void
    {
        $this->assertFalse((new ImportPlan(ImportAction::Create))->hasErrors());
        $this->assertFalse((new ImportPlan(ImportAction::Create, issues: [new ImportIssue('fallback_key_used', null, ImportSeverity::Warning)]))->hasErrors());
        $this->assertTrue((new ImportPlan(ImportAction::Invalid, issues: [new ImportIssue('missing_key')]))->hasErrors());
    }

    public function test_a_record_distinguishes_a_missing_column_from_an_empty_value(): void
    {
        $record = new ImportRecord(7, ['name' => 'Anna', 'phone' => null]);

        $this->assertSame(7, $record->rowNumber);
        $this->assertTrue($record->has('phone'));
        $this->assertNull($record->get('phone'));
        $this->assertFalse($record->has('email'));
        $this->assertNull($record->get('email'));
    }

    public function test_the_context_falls_back_to_the_default_option_value(): void
    {
        $context = new ImportContext(1, 2, ImportMode::DryRun, ['on_existing' => 'skip']);

        $this->assertSame('skip', $context->option('on_existing', 'update'));
        $this->assertSame('ignore', $context->option('empty_value', 'ignore'));
    }

    public function test_a_change_fingerprint_is_stable_independent_of_key_order_and_sensitive_to_values(): void
    {
        $this->assertSame(ImportChange::fingerprint(['a' => 1, 'b' => 'x']), ImportChange::fingerprint(['b' => 'x', 'a' => 1]));
        $this->assertNotSame(ImportChange::fingerprint(['a' => 1]), ImportChange::fingerprint(['a' => 2]));
        $this->assertSame(64, strlen(ImportChange::fingerprint(['a' => null])));

        $change = new ImportChange(ImportOutcome::Updated, 5, ['a' => 1], ImportChange::fingerprint(['a' => 2]));

        $this->assertTrue($change->matches(ImportChange::fingerprint(['a' => 2])));
        $this->assertFalse($change->matches(ImportChange::fingerprint(['a' => 3])));
    }

    public function test_a_change_only_describes_created_or_updated_records(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ImportChange(ImportOutcome::Unchanged, 1, [], 'hash');
    }

    public function test_a_revert_result_carries_its_outcome_and_reason(): void
    {
        $this->assertTrue(RevertResult::reverted()->isReverted());
        $this->assertNull(RevertResult::reverted()->reason);

        $skipped = RevertResult::skipped('record_in_use');

        $this->assertFalse($skipped->isReverted());
        $this->assertSame(RevertOutcome::Skipped, $skipped->outcome);
        $this->assertSame('record_in_use', $skipped->reason);
    }

    public function test_the_revert_guards_consult_every_registered_guard(): void
    {
        $container = new Container;
        $container->bind('test.revert.guard', static fn (): ImportRevertGuard => new class implements ImportRevertGuard
        {
            public function isReferenced(string $target, int $entityId): bool
            {
                return $target === 'customers' && $entityId === 42;
            }
        });
        $container->tag(['test.revert.guard'], ImportRevertGuard::TAG);

        $guards = new ImportRevertGuards($container);

        $this->assertTrue($guards->isReferenced('customers', 42));
        $this->assertFalse($guards->isReferenced('customers', 43));
        $this->assertFalse($guards->isReferenced('products', 42));
    }

    public function test_every_registered_target_can_revert(): void
    {
        foreach (iterator_to_array($this->app->tagged(ImportTarget::TAG), false) as $target) {
            $this->assertTrue(method_exists($target, 'revert'), $target::class.' must implement revert().');
        }
    }

    public function test_the_registered_targets_follow_the_contract(): void
    {
        $targets = iterator_to_array($this->app->tagged(ImportTarget::TAG), false);

        $this->assertNotSame([], $targets);

        $keys = [];

        foreach ($targets as $target) {
            $this->assertInstanceOf(ImportTarget::class, $target);
            $this->assertNotContains($target->key(), $keys, 'Import target keys must be unique.');
            $keys[] = $target->key();

            $this->assertNotSame([], $target->fields());
            $fieldKeys = array_map(static fn ($field): string => $field->key, $target->fields());
            $this->assertSame(array_values(array_unique($fieldKeys)), $fieldKeys, 'Field keys must be unique.');

            foreach ($target->naturalKeys() as $key) {
                foreach ($key as $field) {
                    $this->assertContains($field, $fieldKeys, 'Natural keys must reference declared fields.');
                }
            }

            $this->assertTrue($this->app->make(FeatureFlags::class)->defined($target->featureFlag()));
            $this->assertTrue($this->app->make(TenantPermissions::class)->defined($target->requiredPermission()));
        }
    }
}
