<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use App\Models\User;
use FountainTrade\Core\Contracts\Import\ImportTarget;
use FountainTrade\Import\Models\ImportRun;
use FountainTrade\Import\Support\MigrationState;

final readonly class MigrationOverview
{
    public function __construct(private TargetAccess $access) {}

    /**
     * @return list<MigrationStep>
     */
    public function steps(User $user): array
    {
        $targets = $this->ordered($this->access->visibleTo($user));
        $runs = [];
        $states = [];

        foreach ($targets as $target) {
            $last = $this->lastApplied($target);
            $runs[$target->key()] = [$last, $this->draftAfter($target, $last)];
            $states[$target->key()] = MigrationState::fromRun($last);
        }

        $steps = [];
        $nextAssigned = false;

        foreach ($targets as $target) {
            $key = $target->key();
            $state = $states[$key];
            $waitingFor = $state->isDone() ? [] : $this->unmet($key, $targets, $states);
            $isNext = ! $nextAssigned && ! $state->isDone();
            $nextAssigned = $nextAssigned || $isNext;

            $steps[] = new MigrationStep($target, $state, $runs[$key][0], $runs[$key][1], $waitingFor, $isNext);
        }

        return $steps;
    }

    /**
     * @param  list<MigrationStep>  $steps
     */
    public function complete(array $steps): bool
    {
        foreach ($steps as $step) {
            if (! $step->state->isDone()) {
                return false;
            }
        }

        return $steps !== [];
    }

    /**
     * @param  list<ImportTarget>  $visible
     * @return list<ImportTarget>
     */
    private function ordered(array $visible): array
    {
        $byKey = [];

        foreach ($visible as $target) {
            $byKey[$target->key()] = $target;
        }

        $ordered = [];

        foreach ((array) config('import.migration.order', []) as $key) {
            if (is_string($key) && isset($byKey[$key])) {
                $ordered[] = $byKey[$key];
                unset($byKey[$key]);
            }
        }

        return [...$ordered, ...array_values($byKey)];
    }

    /**
     * @param  list<ImportTarget>  $targets
     * @param  array<string, MigrationState>  $states
     * @return list<ImportTarget>
     */
    private function unmet(string $key, array $targets, array $states): array
    {
        $required = (array) config('import.migration.requires.'.$key, []);
        $unmet = [];

        foreach ($targets as $candidate) {
            if (in_array($candidate->key(), $required, true) && ! $states[$candidate->key()]->isDone()) {
                $unmet[] = $candidate;
            }
        }

        return $unmet;
    }

    private function lastApplied(ImportTarget $target): ?ImportRun
    {
        return ImportRun::query()
            ->where('target', $target->key())
            ->whereIn('status', array_map(static fn ($status): string => $status->value, MigrationState::appliedStatuses()))
            ->orderByDesc('id')
            ->first();
    }

    private function draftAfter(ImportTarget $target, ?ImportRun $last): ?ImportRun
    {
        return ImportRun::query()
            ->where('target', $target->key())
            ->whereIn('status', array_map(static fn ($status): string => $status->value, MigrationState::draftStatuses()))
            ->when($last !== null, static fn ($query) => $query->where('id', '>', $last?->id))
            ->orderByDesc('id')
            ->first();
    }
}
