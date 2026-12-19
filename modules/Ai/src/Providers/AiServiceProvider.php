<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Providers;

use FountainTrade\Ai\Console\ExpireProposalsCommand;
use FountainTrade\Ai\Console\PruneToolCallsCommand;
use FountainTrade\Ai\Llm\ProviderRegistry;
use FountainTrade\Ai\Privacy\AiRetentionRules;
use FountainTrade\Ai\Services\AiDataPurger;
use FountainTrade\Ai\Stock\StockThresholds;
use FountainTrade\Ai\Tools\ActiveCall;
use FountainTrade\Ai\Tools\BuiltInTools;
use FountainTrade\Ai\Tools\ToolRegistry;
use FountainTrade\Ai\Tools\ToolRunner;
use FountainTrade\Core\Contracts\Privacy\RetentionRuleSource;
use FountainTrade\Core\Contracts\Tenancy\TenantDataPurger;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

final class AiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/ai.php', 'ai');

        $this->app->singleton(ToolRegistry::class, static function (): ToolRegistry {
            $registry = new ToolRegistry;

            foreach (BuiltInTools::all() as $tool) {
                $registry->register($tool);
            }

            return $registry;
        });

        $this->app->singleton(ProviderRegistry::class);
        $this->app->bind(StockThresholds::class, static fn (Application $app): StockThresholds => StockThresholds::fromConfig($app->make(ConfigRepository::class)));
        $this->app->scoped(ActiveCall::class);
        $this->app->scoped(ToolRunner::class);
        $this->app->tag([AiDataPurger::class], TenantDataPurger::TAG);
        $this->app->tag([AiRetentionRules::class], RetentionRuleSource::TAG);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'ai');

        $this->commands([PruneToolCallsCommand::class, ExpireProposalsCommand::class]);

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command(PruneToolCallsCommand::NAME)->dailyAt('03:45')->withoutOverlapping();
            $schedule->command(ExpireProposalsCommand::NAME)->hourly()->withoutOverlapping();
        });
    }
}
