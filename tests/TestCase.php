<?php

declare(strict_types=1);

namespace Tests;

use App\Modules\ModuleFeature;
use FountainTrade\Core\Contracts\Features\FeatureChangeOrigin;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Features\ManagesFeatureFlags;
use FountainTrade\Core\Features\FeatureCatalog;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['features.platform_defaults' => []]);
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        set_time_limit(0);

        parent::tearDown();
    }

    /**
     * @return array<class-string, class-string>
     */
    protected function setUpTraits()
    {
        if (! RefreshDatabaseState::$migrated && array_intersect([RefreshDatabase::class, DatabaseTruncation::class], class_uses_recursive(static::class)) !== []) {
            $this->migrateToTheFinalSchema();
        }

        return parent::setUpTraits();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }

    protected function defineFeature(string $flag, string $description = 'Test feature'): void
    {
        $this->app->make(FeatureCatalog::class)->define(
            new ModuleFeature($flag, explode('.', $flag, 2)[0], $description),
        );
    }

    protected function enableFeature(string $flag, ?FeatureScope $scope = null): void
    {
        $this->switchFeature($flag, true, $scope);
    }

    protected function disableFeature(string $flag, ?FeatureScope $scope = null): void
    {
        $this->switchFeature($flag, false, $scope);
    }

    private function migrateToTheFinalSchema(): void
    {
        $kernel = $this->app->make(Kernel::class);

        foreach ([['migrate:fresh', []], ['ft:migrate', ['--contract' => true, '--all' => true]], ['ft:permissions:sync', []], ['ft:plans:seed', []]] as [$command, $parameters]) {
            if ($kernel->call($command, $parameters) !== 0) {
                throw new RuntimeException("{$command} failed while preparing the test schema: ".$kernel->output());
            }
        }

        $kernel->setArtisan(null);
        RefreshDatabaseState::$migrated = true;
    }

    private function switchFeature(string $flag, bool $enabled, ?FeatureScope $scope): void
    {
        $this->app->make(ManagesFeatureFlags::class)->set(
            $flag,
            $scope ?? FeatureScope::platform(),
            $enabled,
            new FeatureChangeOrigin('test', 'phpunit'),
        );
    }
}
