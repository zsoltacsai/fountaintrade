<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Support\MigrationState;

final readonly class MigrationStep
{
    /**
     * @param  list<ImportTarget>  $waitingFor
     */
    public function __construct(
        public ImportTarget $target,
        public MigrationState $state,
        public ?ImportRun $lastRun,
        public ?ImportRun $draft,
        public array $waitingFor,
        public bool $isNext,
    ) {}
}
