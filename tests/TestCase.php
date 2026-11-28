<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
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

        $this->withoutVite();
    }

    /**
     * @return array<class-string, class-string>
     */
    protected function setUpTraits()
    {
        if (! RefreshDatabaseState::$migrated && in_array(RefreshDatabase::class, class_uses_recursive(static::class), true)) {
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

    private function migrateToTheFinalSchema(): void
    {
        $kernel = $this->app->make(Kernel::class);

        foreach ([['migrate:fresh', []], ['ft:migrate', ['--contract' => true, '--all' => true]]] as [$command, $parameters]) {
            if ($kernel->call($command, $parameters) !== 0) {
                throw new RuntimeException("{$command} failed while preparing the test schema: ".$kernel->output());
            }
        }

        $kernel->setArtisan(null);
        RefreshDatabaseState::$migrated = true;
    }
}
