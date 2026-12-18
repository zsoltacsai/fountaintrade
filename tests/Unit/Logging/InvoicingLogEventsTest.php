<?php

declare(strict_types=1);

namespace Tests\Unit\Logging;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class InvoicingLogEventsTest extends TestCase
{
    private const array ALLOWED_KEYS = [
        'alert_id', 'code', 'country', 'delivery_id', 'document_id', 'duration_seconds', 'environment', 'error',
        'exception', 'export_id', 'invoice_id', 'key', 'oldest_seconds', 'operation', 'overdue_reports', 'pending',
        'permanent', 'problems', 'reason', 'recipient_id', 'report_id', 'request_id', 'scope', 'series_id',
        'started_at', 'status', 'tenant_id', 'failure', 'outcome_known', 'halted',
    ];

    private const array REQUIRED_EVENTS = [
        'invoicing_hu.nav.request_failed',
        'invoicing_hu.nav.outage_started',
        'invoicing_hu.nav.outage_ended',
        'invoicing-own.tax_report.halted',
        'invoicing-own.issue.sequence_guard',
        'invoicing.delivery.bounced',
        'invoicing-own.pdf.pending_stale',
    ];

    public function test_every_required_event_is_logged_somewhere(): void
    {
        $events = array_keys($this->events());

        foreach (self::REQUIRED_EVENTS as $event) {
            $this->assertContains($event, $events, $event.' is not logged any more.');
        }
    }

    public function test_the_context_of_the_own_invoicer_and_nav_events_carries_only_identifiers_codes_and_counters(): void
    {
        foreach ($this->events() as $event => $contexts) {
            foreach ($contexts as $context) {
                foreach ($context['keys'] as $key) {
                    $this->assertContains($key, self::ALLOWED_KEYS, sprintf('%s logs the "%s" key (%s): only identifiers, codes and counters may be logged.', $event, $key, $context['file']));
                }
            }
        }
    }

    public function test_exception_details_are_logged_as_the_class_name_only(): void
    {
        foreach ($this->events() as $event => $contexts) {
            foreach ($contexts as $context) {
                foreach ($context['exceptions'] as $value) {
                    $this->assertMatchesRegularExpression('/^\$\w+::class$/', $value, sprintf('%s logs an exception value other than its class name: %s', $event, $value));
                }
            }
        }
    }

    /**
     * @return array<string, list<array{file: string, keys: list<string>, exceptions: list<string>}>>
     */
    private function events(): array
    {
        $events = [];

        foreach ($this->sources() as $path => $source) {
            preg_match_all('/(?:Log::\w+|logger->\w+)\(\s*\'([^\']+)\'\s*,\s*\[/', $source, $matches, PREG_OFFSET_CAPTURE);

            foreach ($matches[1] as $index => [$event]) {
                $start = $matches[0][$index][1] + strlen($matches[0][$index][0]);
                $depth = 1;
                $end = $start;

                while ($depth > 0 && $end < strlen($source)) {
                    $depth += match ($source[$end]) {
                        '[' => 1,
                        ']' => -1,
                        default => 0,
                    };
                    $end++;
                }

                $body = substr($source, $start, $end - $start - 1);
                preg_match_all('/\'([a-z_]+)\'\s*=>/', $body, $keys);
                preg_match_all('/\'(?:error|exception)\'\s*=>\s*([^,\]\n]+)/', $body, $exceptions);
                $events[$event][] = ['file' => $path, 'keys' => $keys[1], 'exceptions' => array_map(trim(...), $exceptions[1])];
            }
        }

        return $events;
    }

    /**
     * @return array<string, string>
     */
    private function sources(): array
    {
        $root = dirname(__DIR__, 3);
        $paths = [];

        foreach (['InvoicingHu', 'InvoicingOwn'] as $module) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/modules/'.$module.'/src', RecursiveDirectoryIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if ($file->getExtension() === 'php') {
                    $paths[] = $file->getPathname();
                }
            }
        }

        $paths[] = $root.'/modules/Invoicing/src/Listeners/ApplyMailDeliveryStatus.php';
        $sources = [];

        foreach ($paths as $path) {
            $sources[str_replace($root.'/', '', str_replace('\\', '/', $path))] = (string) file_get_contents($path);
        }

        return $sources;
    }
}
