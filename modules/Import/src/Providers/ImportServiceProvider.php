<?php

declare(strict_types=1);

namespace FountainTrade\Import\Providers;

use FountainTrade\Import\Console\PruneImports;
use FountainTrade\Import\Services\TargetRegistry;
use Illuminate\Support\ServiceProvider;

final class ImportServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/import.php', 'import');
        $this->app->scoped(TargetRegistry::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'import');

        if ($this->app->runningInConsole()) {
            $this->commands([PruneImports::class]);
        }
    }
}
