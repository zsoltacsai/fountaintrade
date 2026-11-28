<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Str;
use Throwable;

final class SmokeTest extends Command
{
    /** @var array<string, string> */
    public const array PAGES = [
        'health-live' => '/health/live',
        'health-ready' => '/health/ready',
        'home' => '/',
        'login' => '/login',
    ];

    public const string PROBE_TABLE = 'cache';

    protected $signature = 'ft:smoke {--url= : Base URL of the web server to check}';

    protected $description = 'Check the critical pages and a database write and read of a running release';

    public function handle(Factory $http, DatabaseManager $database): int
    {
        $baseUrl = rtrim((string) ($this->option('url') ?: config('app.url')), '/');
        $timeout = (int) config('health.smoke_timeout');

        $results = [];

        foreach (self::PAGES as $name => $path) {
            $results[$name] = $this->attempt(fn (): bool => $http->timeout($timeout)
                ->withoutRedirecting()
                ->get($baseUrl.$path)
                ->status() === 200);
        }

        $results['database-write-read'] = $this->attempt(fn (): bool => $this->writeAndRead($database));

        foreach ($results as $name => $passed) {
            $this->line(sprintf('%s %s', $passed ? 'ok  ' : 'FAIL', $name));
        }

        return in_array(false, $results, true) ? self::FAILURE : self::SUCCESS;
    }

    private function writeAndRead(DatabaseManager $database): bool
    {
        $connection = $database->connection();
        $key = 'ft-smoke:'.Str::ulid()->toString();
        $value = Str::random(32);

        $connection->beginTransaction();

        try {
            $connection->table(self::PROBE_TABLE)->insert(['key' => $key, 'value' => $value, 'expiration' => time() + 60]);

            return $connection->table(self::PROBE_TABLE)->where('key', $key)->value('value') === $value;
        } finally {
            $connection->rollBack();
        }
    }

    /**
     * @param  callable(): bool  $check
     */
    private function attempt(callable $check): bool
    {
        try {
            return $check();
        } catch (Throwable) {
            return false;
        }
    }
}
