<?php

declare(strict_types=1);

namespace App\Deploy;

use Illuminate\Database\Events\MigrationStarted;

final readonly class ContractMigrationGate
{
    public function __construct(private ContractPhase $phase) {}

    public function handle(MigrationStarted $event): void
    {
        if ($event->method !== 'up' || $this->phase->isActive()) {
            return;
        }

        if (ContractMigrations::isContract($event->migration)) {
            throw ContractMigrationOutsidePhase::for($event->name ?? $event->migration::class);
        }
    }
}
