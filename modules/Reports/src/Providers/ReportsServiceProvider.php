<?php

declare(strict_types=1);

namespace FountainTrade\Reports\Providers;

use Illuminate\Support\ServiceProvider;

final class ReportsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'reports');
    }
}
