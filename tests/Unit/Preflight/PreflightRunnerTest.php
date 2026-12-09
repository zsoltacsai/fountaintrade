<?php

declare(strict_types=1);

namespace Tests\Unit\Preflight;

use App\Preflight\CheckResult;
use App\Preflight\CheckStatus;
use App\Preflight\PreflightRunner;
use App\Preflight\PreflightSection;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PreflightRunnerTest extends TestCase
{
    public function test_the_results_of_every_section_are_collected_in_order(): void
    {
        $runner = new PreflightRunner([
            $this->section('one', [CheckResult::ok('a', 'first'), CheckResult::warn('b', 'second')]),
            $this->section('two', [CheckResult::fail('c', 'third')]),
        ]);

        $results = $runner->run();

        $this->assertSame(['a', 'b', 'c'], array_map(static fn (CheckResult $result): string => $result->id, $results));
        $this->assertSame([CheckStatus::Ok, CheckStatus::Warn, CheckStatus::Fail], array_map(static fn (CheckResult $result): CheckStatus => $result->status, $results));
    }

    public function test_a_crashing_section_becomes_a_failure_without_leaking_the_exception_message(): void
    {
        $runner = new PreflightRunner([
            $this->section('broken', new RuntimeException('password=hunter2')),
            $this->section('fine', [CheckResult::ok('a', 'ok')]),
        ]);

        $results = $runner->run();

        $this->assertCount(2, $results);
        $this->assertSame('broken', $results[0]->id);
        $this->assertSame(CheckStatus::Fail, $results[0]->status);
        $this->assertStringContainsString(RuntimeException::class, $results[0]->message);
        $this->assertStringNotContainsString('hunter2', $results[0]->message);
        $this->assertSame('a', $results[1]->id);
    }

    /**
     * @param  list<CheckResult>|RuntimeException  $outcome
     */
    private function section(string $name, array|RuntimeException $outcome): PreflightSection
    {
        return new readonly class($name, $outcome) implements PreflightSection
        {
            /**
             * @param  list<CheckResult>|RuntimeException  $outcome
             */
            public function __construct(private string $name, private array|RuntimeException $outcome) {}

            public function name(): string
            {
                return $this->name;
            }

            public function results(): array
            {
                return $this->outcome instanceof RuntimeException ? throw $this->outcome : $this->outcome;
            }
        };
    }
}
