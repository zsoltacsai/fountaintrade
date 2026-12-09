<?php

declare(strict_types=1);

namespace App\Preflight;

use Throwable;

final readonly class PreflightRunner
{
    /**
     * @param  list<PreflightSection>  $sections
     */
    public function __construct(private array $sections) {}

    /**
     * @return list<CheckResult>
     */
    public function run(): array
    {
        $results = [];

        foreach ($this->sections as $section) {
            try {
                array_push($results, ...$section->results());
            } catch (Throwable $exception) {
                $results[] = CheckResult::fail($section->name(), 'The section could not be evaluated ('.$exception::class.').');
            }
        }

        return $results;
    }
}
