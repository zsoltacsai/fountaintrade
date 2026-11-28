<?php

declare(strict_types=1);

namespace App\Deploy;

use InvalidArgumentException;

final readonly class ContractPolicy
{
    public const int MINIMUM_RELEASES_AFTER_UNUSED = 2;

    public function __construct(
        private ReleaseManifest $manifest,
        private SemanticVersion $installed,
        private SemanticVersion $rollbackTarget,
    ) {}

    public function decide(string $migration, string $path, SemanticVersion $unusedSince): ContractDecision
    {
        $releasesSince = $this->manifest->releasesBetween($unusedSince, $this->installed);

        if ($releasesSince === null) {
            return $this->deferred($migration, $path, $unusedSince, "UnusedSince {$unusedSince->value} is not a release in the release manifest");
        }

        if ($releasesSince < self::MINIMUM_RELEASES_AFTER_UNUSED) {
            return $this->deferred($migration, $path, $unusedSince, sprintf(
                'the installed %s is %d release(s) after UnusedSince %s; at least %d are required',
                $this->installed->value,
                $releasesSince,
                $unusedSince->value,
                self::MINIMUM_RELEASES_AFTER_UNUSED,
            ));
        }

        $targetAfterUnused = $this->manifest->releasesBetween($unusedSince, $this->rollbackTarget);

        if ($targetAfterUnused === null || $targetAfterUnused < 1) {
            return $this->deferred($migration, $path, $unusedSince, "the rollback target {$this->rollbackTarget->value} is not a release after UnusedSince {$unusedSince->value}");
        }

        return new ContractDecision($migration, $path, ContractStatus::Due, "UnusedSince {$unusedSince->value}, installed {$this->installed->value}, rollback target {$this->rollbackTarget->value}", $unusedSince);
    }

    /**
     * @param  iterable<SemanticVersion>  $appliedUnusedSince
     */
    public static function rollbackFloor(ReleaseManifest $manifest, iterable $appliedUnusedSince): ?SemanticVersion
    {
        $floor = null;

        foreach ($appliedUnusedSince as $unusedSince) {
            $candidate = $manifest->next($unusedSince)
                ?? throw new InvalidArgumentException("The release manifest has no release after UnusedSince {$unusedSince->value}; the rollback floor (N+1) is unknown");

            if ($floor === null || $candidate->compare($floor) > 0) {
                $floor = $candidate;
            }
        }

        return $floor;
    }

    private function deferred(string $migration, string $path, SemanticVersion $unusedSince, string $reason): ContractDecision
    {
        return new ContractDecision($migration, $path, ContractStatus::Deferred, $reason, $unusedSince);
    }
}
