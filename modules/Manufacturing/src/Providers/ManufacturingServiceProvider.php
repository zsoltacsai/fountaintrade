<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Providers;

use FountainTrade\Manufacturing\Events\ManufacturingSettingsChanged;
use FountainTrade\Manufacturing\Listeners\RecordManufacturingAudit;
use FountainTrade\Manufacturing\Settings\SettingsStore;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class ManufacturingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(SettingsStore::class);
    }

    public function boot(): void
    {
        $this->loadRoutesFrom(dirname(__DIR__, 2).'/routes/web.php');
        $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations');
        $this->loadTranslationsFrom(dirname(__DIR__, 2).'/lang', 'manufacturing');

        Event::listen(ManufacturingSettingsChanged::class, RecordManufacturingAudit::class);
    }
}
