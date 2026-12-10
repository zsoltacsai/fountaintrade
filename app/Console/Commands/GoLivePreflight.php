<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Preflight\CheckResult;
use App\Preflight\CheckStatus;
use App\Preflight\PreflightRunner;
use Illuminate\Console\Command;

final class GoLivePreflight extends Command
{
    protected $signature = 'ft:preflight {--json : Print the result as JSON} {--strict : Treat warnings as failures}';

    protected $description = 'Check the running configuration against the go-live conditions (no secret value is printed, no business data is changed)';

    public function handle(PreflightRunner $runner): int
    {
        $results = $runner->run();
        $counts = array_fill_keys(array_column(CheckStatus::cases(), 'value'), 0);

        foreach ($results as $result) {
            $counts[$result->status->value]++;
        }

        $failed = $counts['fail'] > 0 || ($this->option('strict') && $counts['warn'] > 0);

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'passed' => ! $failed,
                'counts' => $counts,
                'checks' => array_map(static fn (CheckResult $result): array => [
                    'id' => $result->id,
                    'status' => $result->status->value,
                    'message' => $result->message,
                ], $results),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

            return $failed ? self::FAILURE : self::SUCCESS;
        }

        foreach ($results as $result) {
            $this->line(sprintf('%-4s %s: %s', strtoupper($result->status->value), $result->id, $result->message));
        }

        $this->line(sprintf('preflight: %d ok, %d warn, %d fail', $counts['ok'], $counts['warn'], $counts['fail']));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
