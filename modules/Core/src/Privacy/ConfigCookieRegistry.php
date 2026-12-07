<?php

declare(strict_types=1);

namespace FountainTrade\Core\Privacy;

use FountainTrade\Core\Contracts\Privacy\ConsentCategory;
use FountainTrade\Core\Contracts\Privacy\CookieDefinition;
use FountainTrade\Core\Contracts\Privacy\CookieRegistry;
use Illuminate\Contracts\Config\Repository as ConfigRepository;

final readonly class ConfigCookieRegistry implements CookieRegistry
{
    public const string FIRST_PARTY = 'first_party';

    private const array PURPOSES = [
        'session' => 'core::cookies.purposes.session',
        'xsrf' => 'core::cookies.purposes.xsrf',
        'visitor' => 'core::cookies.purposes.visitor',
        'consent' => 'core::cookies.purposes.consent',
        'appearance' => 'core::cookies.purposes.appearance',
        'sidebar' => 'core::cookies.purposes.sidebar',
    ];

    private const array LIFETIMES = [
        'session' => 'core::cookies.lifetimes.session',
        'year' => 'core::cookies.lifetimes.year',
        'week' => 'core::cookies.lifetimes.week',
    ];

    public function __construct(private ConfigRepository $config) {}

    /**
     * @return list<CookieDefinition>
     */
    public function all(): array
    {
        $entries = $this->config->get('core_privacy.cookies');
        $definitions = [];

        foreach (is_array($entries) ? $entries : [] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $name = $this->name($entry);
            $category = ConsentCategory::tryFrom(is_string($entry['category'] ?? null) ? $entry['category'] : '');

            $purpose = is_string($entry['purpose'] ?? null) ? (self::PURPOSES[$entry['purpose']] ?? null) : null;
            $lifetime = is_string($entry['lifetime'] ?? null) ? (self::LIFETIMES[$entry['lifetime']] ?? null) : null;

            if ($name === '' || $category === null || $purpose === null || $lifetime === null) {
                continue;
            }

            $definitions[] = new CookieDefinition(
                name: $name,
                category: $category,
                purposeKey: $purpose,
                lifetimeKey: $lifetime,
                provider: $this->provider($entry),
            );
        }

        return $definitions;
    }

    /**
     * @return list<CookieDefinition>
     */
    public function forCategory(ConsentCategory $category): array
    {
        return array_values(array_filter(
            $this->all(),
            static fn (CookieDefinition $cookie): bool => $cookie->category === $category,
        ));
    }

    /**
     * @param  array<mixed>  $entry
     */
    private function provider(array $entry): ?string
    {
        $provider = $entry['provider'] ?? self::FIRST_PARTY;

        return is_string($provider) && $provider !== '' && $provider !== self::FIRST_PARTY ? $provider : null;
    }

    /**
     * @param  array<mixed>  $entry
     */
    private function name(array $entry): string
    {
        if (is_string($entry['name'] ?? null)) {
            return $entry['name'];
        }

        $configured = is_string($entry['name_config'] ?? null) ? $this->config->get($entry['name_config']) : null;

        return is_string($configured) ? $configured : '';
    }
}
