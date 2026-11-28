<?php

declare(strict_types=1);

namespace LoadTest;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;

final readonly class LoadTestGuard
{
    public const string ENVIRONMENT = 'loadtest';

    public const string DATABASE = 'loadtest';

    public function __construct(
        private Application $app,
        private Repository $config,
    ) {}

    public function allowsDestructiveWork(): bool
    {
        return $this->app->environment(self::ENVIRONMENT) && $this->databaseName() === self::DATABASE;
    }

    public function refusal(): string
    {
        return sprintf(
            'Refusing to run: APP_ENV must be "%s" and the database must be "%s" (current: "%s", "%s").',
            self::ENVIRONMENT,
            self::DATABASE,
            $this->app->environment(),
            $this->databaseName(),
        );
    }

    private function databaseName(): string
    {
        $connection = $this->config->get('database.default');
        $database = $this->config->get("database.connections.{$connection}.database");

        return is_string($database) ? $database : '';
    }
}
