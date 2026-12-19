<?php

declare(strict_types=1);

namespace FountainTrade\Core\Features;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Features\FeatureChangeOrigin;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Features\ManagesFeatureFlags;
use FountainTrade\Core\Contracts\Features\UnknownFeatureFlag;
use FountainTrade\Core\Events\FeatureFlagChanged;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\ConnectionInterface;
use Psr\Log\LoggerInterface;

final class FeatureFlagService implements FeatureFlags, ManagesFeatureFlags
{
    /** @var array<string, array<string, bool>> */
    private array $resolved = [];

    /** @var array<string, true> */
    private array $warned = [];

    public function __construct(
        private readonly FeatureCatalog $catalog,
        private readonly FeatureValueRepository $values,
        private readonly CurrentFeatureContext $currentContext,
        private readonly ConnectionInterface $database,
        private readonly Dispatcher $events,
        private readonly LoggerInterface $logger,
        private readonly ?FeatureChangeGuards $guards = null,
    ) {}

    public function active(string $flag, ?FeatureContext $context = null): bool
    {
        if (! $this->catalog->has($flag)) {
            $this->warnUndefined($flag);

            return false;
        }

        return $this->resolve($context ?? $this->currentContext->resolve())[$flag] ?? false;
    }

    public function defined(string $flag): bool
    {
        return $this->catalog->has($flag);
    }

    public function enabled(?FeatureContext $context = null): array
    {
        return array_keys(array_filter($this->resolve($context ?? $this->currentContext->resolve())));
    }

    public function set(string $flag, FeatureScope $scope, bool $enabled, FeatureChangeOrigin $origin): bool
    {
        if (! $this->catalog->has($flag)) {
            throw UnknownFeatureFlag::named($flag);
        }

        $previous = $this->database->transaction(function () use ($flag, $scope, $enabled, $origin): ?bool {
            $previous = $this->values->find($flag, $scope, lock: true);

            if (! $enabled && $previous === true) {
                $this->guards?->assertMayDisable($flag, $scope);
            }

            if ($previous !== $enabled) {
                $this->values->store($flag, $scope, $enabled, $origin->actor, $origin->source);
            }

            return $previous;
        });

        if ($previous === $enabled) {
            return false;
        }

        $this->changed($flag, $scope, $previous, $enabled, $origin);

        return true;
    }

    public function forget(string $flag, FeatureScope $scope, FeatureChangeOrigin $origin): bool
    {
        $previous = $this->database->transaction(function () use ($flag, $scope): ?bool {
            $previous = $this->values->find($flag, $scope, lock: true);

            if ($previous === true) {
                $this->guards?->assertMayDisable($flag, $scope);
            }

            if ($previous !== null) {
                $this->values->delete($flag, $scope);
            }

            return $previous;
        });

        if ($previous === null) {
            return false;
        }

        $this->changed($flag, $scope, $previous, null, $origin);

        return true;
    }

    public function purge(array $flags, FeatureChangeOrigin $origin): int
    {
        $rows = $this->database->transaction(function () use ($flags): array {
            $rows = $this->values->rowsForFlags($flags);

            foreach ($rows as $row) {
                if ($row['enabled'] === true) {
                    $this->guards?->assertMayDisable($row['flag'], $row['scope']);
                }
            }

            $this->values->deleteFlags($flags);

            return $rows;
        });

        foreach ($rows as $row) {
            $this->changed($row['flag'], $row['scope'], $row['enabled'], null, $origin);
        }

        return count($rows);
    }

    /**
     * @return array<string, bool>
     */
    private function resolve(FeatureContext $context): array
    {
        $key = $context->key();

        if (isset($this->resolved[$key])) {
            return $this->resolved[$key];
        }

        $scopes = $context->scopes();
        $stored = $this->values->valuesFor($scopes);
        $result = [];
        $defaults = $this->platformDefaults();

        foreach (array_keys($this->catalog->all()) as $flag) {
            $result[$flag] = in_array($flag, $defaults, true);

            foreach ($scopes as $scope) {
                $value = $stored[$scope->key()][$flag] ?? null;

                if ($value !== null) {
                    $result[$flag] = $value;

                    break;
                }
            }
        }

        return $this->resolved[$key] = $result;
    }

    /**
     * @return list<string>
     */
    private function platformDefaults(): array
    {
        $defaults = config('features.platform_defaults');

        return is_array($defaults) ? array_values(array_filter($defaults, is_string(...))) : [];
    }

    private function changed(string $flag, FeatureScope $scope, ?bool $previous, ?bool $current, FeatureChangeOrigin $origin): void
    {
        $this->values->invalidate($scope);
        $this->resolved = [];

        $this->events->dispatch(new FeatureFlagChanged(
            flag: $flag,
            scope: $scope,
            previous: $previous,
            current: $current,
            origin: $origin,
            occurredAt: CarbonImmutable::now(),
        ));
    }

    private function warnUndefined(string $flag): void
    {
        if (isset($this->warned[$flag])) {
            return;
        }

        $this->warned[$flag] = true;
        $this->logger->warning('feature_flag.undefined', ['flag' => $flag]);
    }
}
