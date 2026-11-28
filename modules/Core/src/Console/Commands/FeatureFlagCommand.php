<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Contracts\Features\FeatureChangeOrigin;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Auth\AuthManager;
use Illuminate\Console\Command;
use Illuminate\Contracts\Auth\UserProvider;
use InvalidArgumentException;

abstract class FeatureFlagCommand extends Command
{
    protected const string SCOPE_OPTIONS = '{--platform : Platform scope (every tenant and user)} {--tenant= : Tenant id} {--user= : User id}';

    protected const string ORIGIN_OPTIONS = '{--by= : Who makes the change (default: the operating system user)} {--reason= : Why the change is made}';

    protected function scope(bool $required): ?FeatureScope
    {
        $platform = (bool) $this->option('platform');
        $tenant = $this->stringOption('tenant');
        $user = $this->stringOption('user');

        $given = array_filter([$platform, $tenant !== null, $user !== null]);

        if (count($given) > 1) {
            throw new InvalidArgumentException('Give exactly one of --platform, --tenant or --user.');
        }

        if ($given === []) {
            if ($required) {
                throw new InvalidArgumentException('A scope is required: give exactly one of --platform, --tenant or --user.');
            }

            return null;
        }

        if ($tenant !== null) {
            $scope = FeatureScope::tenant($tenant);

            if (! $this->laravel->make(TenantContext::class)->exists($scope->id)) {
                throw new InvalidArgumentException(sprintf('Tenant [%s] does not exist.', $scope->id));
            }

            return $scope;
        }

        if ($user !== null) {
            $scope = FeatureScope::user($user);

            if ($this->userProvider()?->retrieveById($scope->id) === null) {
                throw new InvalidArgumentException(sprintf('User [%s] does not exist.', $scope->id));
            }

            return $scope;
        }

        return FeatureScope::platform();
    }

    protected function origin(): FeatureChangeOrigin
    {
        $hostname = gethostname();

        return new FeatureChangeOrigin(
            actor: $this->stringOption('by') ?? ('os:'.get_current_user()),
            source: 'console@'.($hostname === false ? 'unknown' : $hostname),
            reason: $this->stringOption('reason'),
        );
    }

    protected function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function userProvider(): ?UserProvider
    {
        $guard = config('auth.defaults.guard');
        $provider = config('auth.guards.'.(is_string($guard) ? $guard : 'web').'.provider');

        return $this->laravel->make(AuthManager::class)->createUserProvider(is_string($provider) ? $provider : null);
    }
}
