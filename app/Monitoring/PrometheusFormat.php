<?php

declare(strict_types=1);

namespace App\Monitoring;

final class PrometheusFormat
{
    /**
     * @param  array<string, mixed>  $metrics
     */
    public static function render(array $metrics): string
    {
        $lines = [];

        $lines[] = '# TYPE ft_queue_jobs gauge';
        foreach ((array) ($metrics['queues'] ?? []) as $queue => $depth) {
            foreach ((array) $depth as $state => $value) {
                if (is_int($value)) {
                    $lines[] = sprintf('ft_queue_jobs{queue="%s",state="%s"} %d', self::label((string) $queue), self::label((string) $state), $value);
                }
            }
        }

        if (is_int($metrics['failed_jobs'] ?? null)) {
            $lines[] = '# TYPE ft_failed_jobs gauge';
            $lines[] = 'ft_failed_jobs '.$metrics['failed_jobs'];
        }

        if (is_int($metrics['scheduler_heartbeat_age_seconds'] ?? null)) {
            $lines[] = '# TYPE ft_scheduler_heartbeat_age_seconds gauge';
            $lines[] = 'ft_scheduler_heartbeat_age_seconds '.$metrics['scheduler_heartbeat_age_seconds'];
        }

        $exceptions = (array) ($metrics['exceptions'] ?? []);
        $lines[] = '# TYPE ft_exceptions_window gauge';
        $lines[] = sprintf('ft_exceptions_window{minutes="%d"} %d', (int) ($exceptions['window_minutes'] ?? 0), (int) ($exceptions['count'] ?? 0));

        array_push($lines, ...self::invoicing((array) ($metrics['invoicing'] ?? [])));

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  array<string, mixed>  $invoicing
     * @return list<string>
     */
    private static function invoicing(array $invoicing): array
    {
        if ($invoicing === []) {
            return [];
        }

        $reports = (array) ($invoicing['tax_reports'] ?? []);
        $pdf = (array) ($invoicing['pdf'] ?? []);
        $nav = (array) ($invoicing['nav'] ?? []);
        $delivery = (array) ($invoicing['delivery'] ?? []);
        $lines = ['# TYPE ft_invoicing_tax_reports gauge'];

        foreach (['pending', 'rejected', 'halted'] as $state) {
            $lines[] = sprintf('ft_invoicing_tax_reports{state="%s"} %d', $state, (int) ($reports[$state] ?? 0));
        }

        if (is_int($reports['oldest_pending_age_seconds'] ?? null)) {
            $lines[] = '# TYPE ft_invoicing_tax_report_oldest_pending_age_seconds gauge';
            $lines[] = 'ft_invoicing_tax_report_oldest_pending_age_seconds '.$reports['oldest_pending_age_seconds'];
        }

        $lines[] = '# TYPE ft_invoicing_pending_pdfs gauge';
        $lines[] = 'ft_invoicing_pending_pdfs '.(int) ($pdf['pending'] ?? 0);

        if (is_int($pdf['oldest_pending_age_seconds'] ?? null)) {
            $lines[] = '# TYPE ft_invoicing_pending_pdf_oldest_age_seconds gauge';
            $lines[] = 'ft_invoicing_pending_pdf_oldest_age_seconds '.$pdf['oldest_pending_age_seconds'];
        }

        $lines[] = '# TYPE ft_invoicing_duration_seconds gauge';

        foreach (['issue_to_accepted' => (array) ($invoicing['issue_to_accepted_seconds'] ?? []), 'pdf_completion' => (array) ($pdf['completion_seconds'] ?? [])] as $name => $summary) {
            foreach (['0.5' => 'median', '0.95' => 'p95'] as $quantile => $key) {
                if (is_int($summary[$key] ?? null)) {
                    $lines[] = sprintf('ft_invoicing_duration_seconds{measure="%s",quantile="%s"} %d', $name, $quantile, $summary[$key]);
                }
            }
        }

        $lines[] = '# TYPE ft_invoicing_nav_breaker_open gauge';
        $lines[] = 'ft_invoicing_nav_breaker_open '.(($nav['breaker_open'] ?? false) === true ? 1 : 0);
        $lines[] = '# TYPE ft_invoicing_nav_calls gauge';

        foreach ((array) ($nav['operations'] ?? []) as $operation) {
            $operation = (array) $operation;
            $label = self::label((string) ($operation['operation'] ?? ''));
            $lines[] = sprintf('ft_invoicing_nav_calls{operation="%s",outcome="total"} %d', $label, (int) ($operation['total'] ?? 0));
            $lines[] = sprintf('ft_invoicing_nav_calls{operation="%s",outcome="failed"} %d', $label, (int) ($operation['failed'] ?? 0));
        }

        $lines[] = '# TYPE ft_invoicing_deliveries gauge';

        foreach (['handed_over', 'bounced', 'complained'] as $outcome) {
            $lines[] = sprintf('ft_invoicing_deliveries{outcome="%s"} %d', $outcome, (int) ($delivery[$outcome] ?? 0));
        }

        return $lines;
    }

    private static function label(string $value): string
    {
        return preg_replace('/[^a-zA-Z0-9_.-]/', '_', $value) ?? '';
    }
}
