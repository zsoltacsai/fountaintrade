<?php

declare(strict_types=1);

namespace LoadTest;

use Illuminate\Support\ServiceProvider;
use LoadTest\Console\DatabaseSizeCommand;
use LoadTest\Console\GenerateCommand;
use LoadTest\Console\GenerateDaysCommand;

final class LoadTestServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $root = dirname(__DIR__);

        $this->loadMigrationsFrom($root.'/database/migrations');

        $this->loadRoutesFrom($root.'/routes.php');

        if ($this->app->runningInConsole()) {
            $this->commands([GenerateCommand::class, GenerateDaysCommand::class, DatabaseSizeCommand::class]);
        }
    }
}
