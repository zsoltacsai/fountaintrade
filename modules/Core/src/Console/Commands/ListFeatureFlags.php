<?php

declare(strict_types=1);

namespace FountainTrade\Core\Console\Commands;

use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Features\FeatureCatalog;
use FountainTrade\Core\Features\FeatureValueRepository;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class ListFeatureFlags extends Command
{
    protected $signature = 'ft:flag:list'
        .' {--tenant= : Also show the effective value for this tenant}'
        .' {--user= : Also show the effective value for this user}';

    protected $description = 'List the defined feature flags and their stored values';

    public function handle(FeatureCatalog $catalog, FeatureValueRepository $values, FeatureFlags $flags): int
    {
        try {
            $context = $this->featureContext();
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $summary = $values->summary();
        $headers = ['Flag', 'Module', 'Since', 'Platform', 'Tenants on/off', 'Users on/off'];

        if ($context !== null) {
            $headers[] = 'Effective';
        }

        $headers[] = 'Description';
        $rows = [];

        foreach ($catalog->all() as $name => $feature) {
            $row = [$name, $feature->module, $feature->since ?? '-', ...$this->stored($summary[$name] ?? null)];

            if ($context !== null) {
                $row[] = $flags->active($name, $context) ? 'on' : 'off';
            }

            $row[] = $feature->description;
            $rows[] = $row;
        }

        foreach (array_diff(array_keys($summary), array_keys($catalog->all())) as $name) {
            $row = [$name, '(undefined)', '-', ...$this->stored($summary[$name])];

            if ($context !== null) {
                $row[] = 'off';
            }

            $row[] = 'Not defined in any module.json; remove with ft:flag:purge --undefined';
            $rows[] = $row;
        }

        if ($rows === []) {
            $this->components->info('No feature flags are defined.');

            return self::SUCCESS;
        }

        $this->table($headers, $rows);

        return self::SUCCESS;
    }

    private function featureContext(): ?FeatureContext
    {
        $tenant = $this->stringOption('tenant');
        $user = $this->stringOption('user');

        if ($tenant === null && $user === null) {
            return null;
        }

        $context = new FeatureContext($tenant, $user);
        $context->scopes();

        return $context;
    }

    /**
     * @param  array{platform: bool|null, tenant_on: int, tenant_off: int, user_on: int, user_off: int}|null  $summary
     * @return list<string>
     */
    private function stored(?array $summary): array
    {
        if ($summary === null) {
            return ['-', '0/0', '0/0'];
        }

        return [
            $summary['platform'] === null ? '-' : ($summary['platform'] ? 'on' : 'off'),
            $summary['tenant_on'].'/'.$summary['tenant_off'],
            $summary['user_on'].'/'.$summary['user_off'],
        ];
    }

    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
