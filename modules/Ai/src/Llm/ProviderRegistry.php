<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Llm;

use Closure;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory;

final class ProviderRegistry
{
    public const string LIVE_FLAG = 'ai.live-model';

    public const string DEFAULT_PROFILE = 'fake';

    /**
     * @var array<string, Closure(ProviderProfile): ModelProvider>
     */
    private array $drivers = [];

    public function __construct(
        private readonly ConfigRepository $config,
        private readonly Container $container,
        private readonly FeatureFlags $features,
        private readonly Application $application,
    ) {
        $this->drivers[OpenAiCompatibleProvider::DRIVER] = fn (ProviderProfile $profile): ModelProvider => new OpenAiCompatibleProvider(
            $this->container->make(Factory::class),
            $profile,
        );
    }

    /**
     * @param  Closure(ProviderProfile): ModelProvider  $factory
     */
    public function extend(string $driver, Closure $factory): void
    {
        $this->drivers[$driver] = $factory;
    }

    /**
     * @return list<string>
     */
    public function profiles(): array
    {
        $profiles = $this->config->get('ai.models.profiles', []);

        return is_array($profiles) ? array_values(array_filter(array_keys($profiles), is_string(...))) : [];
    }

    public function defaultProfile(): string
    {
        $default = $this->config->get('ai.models.default', self::DEFAULT_PROFILE);

        return is_string($default) && $default !== '' ? $default : self::DEFAULT_PROFILE;
    }

    /**
     * @throws ModelProviderUnavailable
     */
    public function resolve(?string $profile = null): ModelProvider
    {
        $name = $profile ?? $this->defaultProfile();
        $settings = $this->config->get('ai.models.profiles.'.$name);

        if (! is_array($settings) || preg_match('/^[a-z][a-z0-9_-]{0,31}$/', $name) !== 1) {
            throw new ModelProviderUnavailable(ModelProviderUnavailable::UNKNOWN_PROFILE);
        }

        $driver = $settings['driver'] ?? null;

        if (! is_string($driver)) {
            throw new ModelProviderUnavailable(ModelProviderUnavailable::UNKNOWN_DRIVER);
        }

        $options = [];

        foreach ($settings as $key => $value) {
            if (is_string($key) && $key !== 'driver') {
                $options[$key] = $value;
            }
        }

        $resolved = new ProviderProfile($name, $driver, $options);

        if ($driver === 'fake') {
            if ($this->application->environment('production')) {
                throw new ModelProviderUnavailable(ModelProviderUnavailable::FAKE_IN_PRODUCTION);
            }

            return isset($this->drivers['fake']) ? ($this->drivers['fake'])($resolved) : new FakeModelProvider($name);
        }

        if (! isset($this->drivers[$driver])) {
            throw new ModelProviderUnavailable(ModelProviderUnavailable::UNKNOWN_DRIVER);
        }

        if (! $this->features->active(self::LIVE_FLAG)) {
            throw new ModelProviderUnavailable(ModelProviderUnavailable::LIVE_MODEL_DISABLED);
        }

        return ($this->drivers[$driver])($resolved);
    }
}
