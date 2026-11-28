<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Contracts\Features\ManagesFeatureFlags;
use InvalidArgumentException;

abstract class SwitchFeatureFlag extends FeatureFlagCommand
{
    protected function change(ManagesFeatureFlags $flags, bool $enabled): int
    {
        $flag = $this->argument('flag');

        try {
            $scope = $this->scope(required: true);
            assert($scope !== null);

            $changed = $flags->set($flag, $scope, $enabled, $this->origin());
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $state = $enabled ? 'on' : 'off';

        if ($changed) {
            $this->components->info(sprintf('Feature flag [%s] is now %s for [%s].', $flag, $state, $scope->key()));
        } else {
            $this->components->info(sprintf('Feature flag [%s] was already %s for [%s].', $flag, $state, $scope->key()));
        }

        return self::SUCCESS;
    }
}
