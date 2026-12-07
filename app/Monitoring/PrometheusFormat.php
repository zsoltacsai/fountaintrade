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

        return implode("\n", $lines)."\n";
    }

    private static function label(string $value): string
    {
        return preg_replace('/[^a-zA-Z0-9_.-]/', '_', $value) ?? '';
    }
}
