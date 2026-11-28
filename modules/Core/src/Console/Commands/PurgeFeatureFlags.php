<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Contracts\Features\ManagesFeatureFlags;
use FountainTrade\Core\Contracts\Features\UnknownFeatureFlag;
use FountainTrade\Core\Features\FeatureCatalog;
use FountainTrade\Core\Features\FeatureValueRepository;
use Illuminate\Console\ConfirmableTrait;
use InvalidArgumentException;

final class PurgeFeatureFlags extends FeatureFlagCommand
{
    use ConfirmableTrait;

    protected $signature = 'ft:flag:purge {flags?* : Feature flags whose stored values are removed}'
        .' {--undefined : Remove the stored values of every flag that is no longer defined}'
        .' '.self::SCOPE_OPTIONS.' '.self::ORIGIN_OPTIONS
        .' {--force : Run without confirmation in production}';

    protected $description = 'Remove stored feature flag values (all scopes, or only the given scope)';

    public function handle(ManagesFeatureFlags $flags, FeatureCatalog $catalog, FeatureValueRepository $values): int
    {
        try {
            $scope = $this->scope(required: false);
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        /** @var list<string> $names */
        $names = array_values(array_filter((array) $this->argument('flags'), is_string(...)));

        if ($this->option('undefined')) {
            $names = [...$names, ...array_values(array_filter($values->storedFlags(), fn (string $flag): bool => ! $catalog->has($flag)))];
        } else {
            $unknown = array_values(array_filter($names, fn (string $name): bool => ! $catalog->has($name)));

            if ($unknown !== []) {
                foreach ($unknown as $name) {
                    $this->components->error(UnknownFeatureFlag::named($name)->getMessage());
                }

                return self::FAILURE;
            }
        }

        $names = array_values(array_unique($names));

        if ($names === []) {
            if ($this->option('undefined')) {
                $this->components->info('There are no stored values of undefined feature flags.');

                return self::SUCCESS;
            }

            $this->components->error('Give at least one feature flag or --undefined.');

            return self::FAILURE;
        }

        if (! $this->confirmToProceed('Stored feature flag values will be removed: '.implode(', ', $names))) {
            return self::FAILURE;
        }

        $origin = $this->origin();

        if ($scope !== null) {
            $removed = 0;

            foreach ($names as $name) {
                $removed += (int) $flags->forget($name, $scope, $origin);
            }
        } else {
            $removed = $flags->purge($names, $origin);
        }

        $this->components->info(sprintf('Removed %d stored value(s) of: %s.', $removed, implode(', ', $names)));

        return self::SUCCESS;
    }
}
