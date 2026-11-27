<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\ModuleManager;
use Illuminate\Support\ServiceProvider;

final class ModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleManager::class, fn (): ModuleManager => new ModuleManager($this->app->basePath('modules')));

        foreach ($this->app->make(ModuleManager::class)->providers() as $provider) {
            $this->app->register($provider);
        }
    }
}
