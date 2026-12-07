<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

interface ImportRevertGuard
{
    public const string TAG = 'core.import.revert_guards';

    public function isReferenced(string $target, int $entityId): bool;
}
