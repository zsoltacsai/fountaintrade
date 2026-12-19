<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Providers;

use FountainTrade\Ai\Tools\BuiltInTools;
use FountainTrade\Ai\Tools\ToolRegistry;
use FountainTrade\Ai\Tools\ToolRunner;
use Illuminate\Support\ServiceProvider;

final class AiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ToolRegistry::class, static function (): ToolRegistry {
            $registry = new ToolRegistry;

            foreach (BuiltInTools::all() as $tool) {
                $registry->register($tool);
            }

            return $registry;
        });

        $this->app->scoped(ToolRunner::class);
    }
}
