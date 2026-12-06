<?php

declare(strict_types=1);

namespace FountainTrade\Import\Providers;

use FountainTrade\Import\Console\PruneImports;
use FountainTrade\Import\Http\Middleware\EnsureAnyImportTargetIsActive;
use FountainTrade\Import\Profiles\ProfileRepository;
use FountainTrade\Import\Services\TargetRegistry;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

final class ImportServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/import.php', 'import');
        $this->app->scoped(TargetRegistry::class);
        $this->app->singleton(ProfileRepository::class);
    }

    public function boot(): void
    {
        $this->app->make(Router::class)->aliasMiddleware(EnsureAnyImportTargetIsActive::ALIAS, EnsureAnyImportTargetIsActive::class);
        $this->app->make(HttpKernel::class)->addToMiddlewarePriorityBefore(AuthenticatesRequests::class, EnsureAnyImportTargetIsActive::class);

        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'import');

        if ($this->app->runningInConsole()) {
            $this->commands([PruneImports::class]);
        }
    }
}
