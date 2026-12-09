<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\ErrorReporting\ErrorReporter;
use Illuminate\Console\Command;

final class SendTestErrorReport extends Command
{
    protected $signature = 'error-reporting:test';

    protected $description = 'Send one test event to the configured error reporting service';

    public function handle(ErrorReporter $reporter): int
    {
        if (! $reporter->enabled()) {
            $this->components->error('Error reporting is off: ERROR_REPORTING_DSN is empty or not a valid DSN, or the sample rate is 0.');

            return self::FAILURE;
        }

        $status = $reporter->sendTestEvent();

        if ($status === null || $status >= 400) {
            $this->components->error('The test event was not accepted'.($status === null ? ' (no answer).' : " (HTTP {$status})."));

            return self::FAILURE;
        }

        $this->components->info("The test event was accepted (HTTP {$status}).");

        return self::SUCCESS;
    }
}
