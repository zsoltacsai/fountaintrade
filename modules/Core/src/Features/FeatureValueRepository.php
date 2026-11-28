<?php

declare(strict_types=1);

namespace FountainTrade\Core\Features;

use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\Core\Contracts\Features\FeatureScopeType;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

final readonly class FeatureValueRepository
{
    public const string TABLE = 'core_feature_flags';

    public function __construct(
        private ConnectionInterface $database,
        private CacheRepository $cache,
        private int $ttl,
        private string $prefix,
    ) {}

    /**
     * @param  list<FeatureScope>  $scopes
     * @return array<string, array<string, bool>>
     */
    public function valuesFor(array $scopes): array
    {
        $keys = [];

        foreach ($scopes as $scope) {
            $keys[$scope->key()] = $this->cacheKey($scope);
        }

        $cached = $this->cache->many(array_values($keys));
        $values = [];
        $missing = [];

        foreach ($scopes as $scope) {
            $hit = $cached[$keys[$scope->key()]] ?? null;

            if (is_array($hit)) {
                $values[$scope->key()] = $this->booleanMap($hit);
            } else {
                $missing[] = $scope;
            }
        }

        if ($missing === []) {
            return $values;
        }

        $loaded = $this->load($missing);
        $fresh = [];

        foreach ($missing as $scope) {
            $values[$scope->key()] = $loaded[$scope->key()] ?? [];
            $fresh[$keys[$scope->key()]] = $values[$scope->key()];
        }

        $this->cache->putMany($fresh, $this->ttl);

        return $values;
    }

    public function find(string $flag, FeatureScope $scope, bool $lock = false): ?bool
    {
        $query = $this->scoped($flag, $scope);

        if ($lock) {
            $query->lockForUpdate();
        }

        $value = $query->value('enabled');

        return $value === null ? null : (bool) $value;
    }

    public function store(string $flag, FeatureScope $scope, bool $enabled, string $actor, string $source): void
    {
        $now = Carbon::now();

        $this->query()->upsert(
            [[
                'flag' => $flag,
                'scope_type' => $scope->type->value,
                'scope_id' => $scope->id,
                'enabled' => $enabled,
                'changed_by' => mb_substr($actor, 0, 191),
                'changed_from' => mb_substr($source, 0, 191),
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['flag', 'scope_type', 'scope_id'],
            ['enabled', 'changed_by', 'changed_from', 'updated_at'],
        );
    }

    public function delete(string $flag, FeatureScope $scope): void
    {
        $this->scoped($flag, $scope)->delete();
    }

    /**
     * @param  list<string>  $flags
     * @return list<array{flag: string, scope: FeatureScope, enabled: bool}>
     */
    public function rowsForFlags(array $flags): array
    {
        if ($flags === []) {
            return [];
        }

        $rows = [];

        foreach ($this->query()->whereIn('flag', $flags)->orderBy('flag')->orderBy('scope_type')->orderBy('scope_id')->get() as $row) {
            $parsed = $this->row($row);

            if ($parsed !== null) {
                $rows[] = $parsed;
            }
        }

        return $rows;
    }

    /**
     * @param  list<string>  $flags
     */
    public function deleteFlags(array $flags): void
    {
        if ($flags !== []) {
            $this->query()->whereIn('flag', $flags)->delete();
        }
    }

    /**
     * @return list<string>
     */
    public function storedFlags(): array
    {
        $flags = [];

        foreach ($this->query()->distinct()->orderBy('flag')->pluck('flag') as $flag) {
            $flags[] = is_string($flag) ? $flag : '';
        }

        return $flags;
    }

    /**
     * @return array<string, array{platform: bool|null, tenant_on: int, tenant_off: int, user_on: int, user_off: int}>
     */
    public function summary(): array
    {
        $summary = [];

        $rows = $this->query()
            ->select(['flag', 'scope_type', 'enabled'])
            ->selectRaw('count(*) as total')
            ->groupBy('flag', 'scope_type', 'enabled')
            ->get();

        foreach ($rows as $row) {
            $scopeType = FeatureScopeType::tryFrom($this->string($row, 'scope_type'));

            if ($scopeType === null) {
                continue;
            }

            $flag = $this->string($row, 'flag');
            $summary[$flag] ??= ['platform' => null, 'tenant_on' => 0, 'tenant_off' => 0, 'user_on' => 0, 'user_off' => 0];
            $enabled = (bool) ($row->enabled ?? false);
            $total = (int) $this->string($row, 'total');

            match ($scopeType) {
                FeatureScopeType::Platform => $summary[$flag]['platform'] = $enabled,
                FeatureScopeType::Tenant => $summary[$flag][$enabled ? 'tenant_on' : 'tenant_off'] += $total,
                FeatureScopeType::User => $summary[$flag][$enabled ? 'user_on' : 'user_off'] += $total,
            };
        }

        return $summary;
    }

    public function invalidate(FeatureScope $scope): void
    {
        $this->cache->forget($this->cacheKey($scope));
    }

    /**
     * @param  list<FeatureScope>  $scopes
     * @return array<string, array<string, bool>>
     */
    private function load(array $scopes): array
    {
        $rows = $this->query()
            ->where(function (Builder $query) use ($scopes): void {
                foreach ($scopes as $scope) {
                    $query->orWhere(function (Builder $query) use ($scope): void {
                        $query->where('scope_type', $scope->type->value)->where('scope_id', $scope->id);
                    });
                }
            })
            ->get(['flag', 'scope_type', 'scope_id', 'enabled']);

        $values = [];

        foreach ($rows as $row) {
            $parsed = $this->row($row);

            if ($parsed !== null) {
                $values[$parsed['scope']->key()][$parsed['flag']] = $parsed['enabled'];
            }
        }

        return $values;
    }

    /**
     * @return array{flag: string, scope: FeatureScope, enabled: bool}|null
     */
    private function row(object $row): ?array
    {
        $type = FeatureScopeType::tryFrom($this->string($row, 'scope_type'));

        if ($type === null) {
            return null;
        }

        try {
            $scope = FeatureScope::of($type, $this->string($row, 'scope_id'));
        } catch (InvalidArgumentException) {
            return null;
        }

        return [
            'flag' => $this->string($row, 'flag'),
            'scope' => $scope,
            'enabled' => (bool) ($row->enabled ?? false),
        ];
    }

    private function string(object $row, string $column): string
    {
        $value = $row->{$column} ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param  array<mixed>  $values
     * @return array<string, bool>
     */
    private function booleanMap(array $values): array
    {
        $map = [];

        foreach ($values as $flag => $enabled) {
            if (is_string($flag) && is_bool($enabled)) {
                $map[$flag] = $enabled;
            }
        }

        return $map;
    }

    private function scoped(string $flag, FeatureScope $scope): Builder
    {
        return $this->query()
            ->where('flag', $flag)
            ->where('scope_type', $scope->type->value)
            ->where('scope_id', $scope->id);
    }

    private function cacheKey(FeatureScope $scope): string
    {
        return $this->prefix.$scope->key();
    }

    private function query(): Builder
    {
        return $this->database->table(self::TABLE);
    }
}
