<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Health\ReadinessProbe;
use App\Monitoring\HostStatusReader;
use App\Monitoring\MetricsCollector;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final readonly class SystemController
{
    public function __invoke(ReadinessProbe $probe, MetricsCollector $metrics, HostStatusReader $host): Response
    {
        return Inertia::render('admin/System', [
            'checks' => $probe->run(),
            'metrics' => $metrics->collect(),
            'host' => $host->read(),
            'runtime' => [
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'environment' => app()->environment(),
                'debug' => (bool) config('app.debug'),
                'timezone' => (string) config('app.timezone'),
                'queue' => (string) config('queue.default'),
                'cache' => (string) config('cache.default'),
                'database' => (string) config('database.default'),
                'filesystem' => (string) config('filesystems.default'),
            ],
            'counts' => [
                'tenants' => DB::table('tenants')->count(),
                'users' => DB::table('users')->count(),
                'audit_entries' => DB::table('core_audit_logs')->count(),
                'consent_entries' => DB::table('core_consent_logs')->count(),
                'pending_jobs' => DB::table('jobs')->count(),
                'failed_jobs' => DB::table('failed_jobs')->count(),
            ],
        ]);
    }
}
