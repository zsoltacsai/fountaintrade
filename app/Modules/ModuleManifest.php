<?php

declare(strict_types=1);

namespace App\Modules;

use Illuminate\Support\ServiceProvider;
use JsonException;

final readonly class ModuleManifest
{
    private const string NAME_PATTERN = '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/';

    private const string VERSION_PATTERN = '/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/';

    private const string FEATURE_PATTERN = '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*(?:\.[a-z0-9]+(?:-[a-z0-9]+)*)+$/';

    private const array KNOWN_KEYS = [
        'name', 'version', 'description', 'requires', 'provides', 'permissions',
        'plans', 'settings', 'navigation', 'providers', 'features',
    ];

    private const array KNOWN_FEATURE_KEYS = ['description', 'since', 'hidden'];

    private const array KNOWN_PERMISSION_KEYS = ['description', 'roles', 'unused_since'];

    /**
     * @param  array<string, string>  $requires
     * @param  list<string>  $provides
     * @param  array<string, ModulePermission>  $permissions
     * @param  list<string>  $plans
     * @param  list<class-string<ServiceProvider>>  $providers
     * @param  array<string, ModuleFeature>  $features
     */
    public function __construct(
        public string $name,
        public string $version,
        public string $path,
        public string $description = '',
        public array $requires = [],
        public array $provides = [],
        public array $permissions = [],
        public array $plans = [],
        public ?string $settings = null,
        public ?string $navigation = null,
        public array $providers = [],
        public array $features = [],
    ) {}

    public static function fromFile(string $file): self
    {
        if (! is_file($file)) {
            throw InvalidModuleManifest::at($file, 'file not found');
        }

        try {
            $data = json_decode((string) file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw InvalidModuleManifest::at($file, 'malformed JSON ('.$exception->getMessage().')');
        }

        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            throw InvalidModuleManifest::at($file, 'the root must be a JSON object');
        }

        $manifest = self::fromArray($data, dirname($file), $file);

        self::assertComposerVersionMatches($manifest, $file);

        return $manifest;
    }

    private static function assertComposerVersionMatches(self $manifest, string $source): void
    {
        $composerFile = $manifest->path.DIRECTORY_SEPARATOR.'composer.json';

        if (! is_file($composerFile)) {
            return;
        }

        try {
            $composer = json_decode((string) file_get_contents($composerFile), true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw InvalidModuleManifest::at($source, 'the module composer.json is malformed ('.$exception->getMessage().')');
        }

        $composerVersion = is_array($composer) ? ($composer['version'] ?? null) : null;

        if ($composerVersion !== null && $composerVersion !== $manifest->version) {
            throw InvalidModuleManifest::at($source, sprintf(
                'version %s does not match composer.json version %s',
                $manifest->version,
                is_scalar($composerVersion) ? (string) $composerVersion : get_debug_type($composerVersion),
            ));
        }
    }

    /**
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data, string $path, ?string $source = null): self
    {
        $source ??= $path.DIRECTORY_SEPARATOR.'module.json';

        $unknown = array_diff(array_keys($data), self::KNOWN_KEYS);

        if ($unknown !== []) {
            throw InvalidModuleManifest::at($source, 'unknown keys: '.implode(', ', $unknown));
        }

        $name = $data['name'] ?? null;

        if (! is_string($name) || preg_match(self::NAME_PATTERN, $name) !== 1) {
            throw InvalidModuleManifest::at($source, '"name" must be a lowercase kebab-case string');
        }

        $version = $data['version'] ?? null;

        if (! is_string($version) || preg_match(self::VERSION_PATTERN, $version) !== 1) {
            throw InvalidModuleManifest::at($source, '"version" must be a semantic version (e.g. 2.0.0)');
        }

        $description = $data['description'] ?? '';

        if (! is_string($description)) {
            throw InvalidModuleManifest::at($source, '"description" must be a string');
        }

        return new self(
            name: $name,
            version: $version,
            path: $path,
            description: $description,
            requires: self::requires($data['requires'] ?? [], $name, $source),
            provides: self::stringList($data, 'provides', $source),
            permissions: self::permissions($data['permissions'] ?? [], $name, $source),
            plans: self::stringList($data, 'plans', $source),
            settings: self::moduleFile($data, 'settings', $path, $source),
            navigation: self::moduleFile($data, 'navigation', $path, $source),
            providers: self::providers($data, $source),
            features: self::features($data['features'] ?? [], $name, $source),
        );
    }

    /**
     * @return array<string, ModuleFeature>
     */
    private static function features(mixed $features, string $module, string $source): array
    {
        if (! is_array($features) || ($features !== [] && array_is_list($features))) {
            throw InvalidModuleManifest::at($source, '"features" must be an object of flag name => definition');
        }

        $result = [];

        foreach ($features as $flag => $definition) {
            if (! is_string($flag) || preg_match(self::FEATURE_PATTERN, $flag) !== 1) {
                throw InvalidModuleManifest::at($source, sprintf('"features" contains an invalid flag name [%s]', $flag));
            }

            if (! str_starts_with($flag, $module.'.')) {
                throw InvalidModuleManifest::at($source, sprintf('feature flag [%s] must start with the module name [%s.]', $flag, $module));
            }

            if (! is_array($definition) || ($definition !== [] && array_is_list($definition))) {
                throw InvalidModuleManifest::at($source, sprintf('"features.%s" must be an object', $flag));
            }

            $unknown = array_diff(array_keys($definition), self::KNOWN_FEATURE_KEYS);

            if ($unknown !== []) {
                throw InvalidModuleManifest::at($source, sprintf('"features.%s" has unknown keys: %s', $flag, implode(', ', $unknown)));
            }

            $description = $definition['description'] ?? null;

            if (! is_string($description) || trim($description) === '') {
                throw InvalidModuleManifest::at($source, sprintf('"features.%s.description" must be a non-empty string', $flag));
            }

            $since = $definition['since'] ?? null;

            if ($since !== null && (! is_string($since) || preg_match(self::VERSION_PATTERN, $since) !== 1)) {
                throw InvalidModuleManifest::at($source, sprintf('"features.%s.since" must be a semantic version', $flag));
            }

            $hidden = $definition['hidden'] ?? false;

            if (! is_bool($hidden)) {
                throw InvalidModuleManifest::at($source, sprintf('"features.%s.hidden" must be a boolean', $flag));
            }

            $result[$flag] = new ModuleFeature($flag, $module, $description, $since, $hidden);
        }

        return $result;
    }

    /**
     * @return array<string, ModulePermission>
     */
    private static function permissions(mixed $permissions, string $module, string $source): array
    {
        if (! is_array($permissions)) {
            throw InvalidModuleManifest::at($source, '"permissions" must be a list of permission names or an object of permission name => definition');
        }

        $definitions = array_is_list($permissions)
            ? array_fill_keys(self::stringList(['permissions' => $permissions], 'permissions', $source), [])
            : $permissions;

        $result = [];

        foreach ($definitions as $permission => $definition) {
            if (! is_string($permission) || preg_match(self::FEATURE_PATTERN, $permission) !== 1) {
                throw InvalidModuleManifest::at($source, sprintf('"permissions" contains an invalid permission name [%s]', $permission));
            }

            if (! str_starts_with($permission, $module.'.')) {
                throw InvalidModuleManifest::at($source, sprintf('permission [%s] must start with the module name [%s.]', $permission, $module));
            }

            if (! is_array($definition) || ($definition !== [] && array_is_list($definition))) {
                throw InvalidModuleManifest::at($source, sprintf('"permissions.%s" must be an object', $permission));
            }

            $unknown = array_diff(array_keys($definition), self::KNOWN_PERMISSION_KEYS);

            if ($unknown !== []) {
                throw InvalidModuleManifest::at($source, sprintf('"permissions.%s" has unknown keys: %s', $permission, implode(', ', $unknown)));
            }

            $description = $definition['description'] ?? '';

            if (! is_string($description)) {
                throw InvalidModuleManifest::at($source, sprintf('"permissions.%s.description" must be a string', $permission));
            }

            $roles = $definition['roles'] ?? [];

            if (! is_array($roles) || ! array_is_list($roles)) {
                throw InvalidModuleManifest::at($source, sprintf('"permissions.%s.roles" must be a list of role names', $permission));
            }

            $roleNames = [];

            foreach ($roles as $role) {
                if (! is_string($role) || preg_match(self::NAME_PATTERN, $role) !== 1) {
                    throw InvalidModuleManifest::at($source, sprintf('"permissions.%s.roles" must contain kebab-case role names', $permission));
                }

                $roleNames[] = $role;
            }

            if (count($roleNames) !== count(array_unique($roleNames))) {
                throw InvalidModuleManifest::at($source, sprintf('"permissions.%s.roles" contains duplicates', $permission));
            }

            $unusedSince = $definition['unused_since'] ?? null;

            if ($unusedSince !== null && (! is_string($unusedSince) || preg_match(self::VERSION_PATTERN, $unusedSince) !== 1)) {
                throw InvalidModuleManifest::at($source, sprintf('"permissions.%s.unused_since" must be a semantic version', $permission));
            }

            $result[$permission] = new ModulePermission($permission, $module, $description, $roleNames, $unusedSince);
        }

        return $result;
    }

    /**
     * @return array<string, string>
     */
    private static function requires(mixed $requires, string $name, string $source): array
    {
        if (! is_array($requires) || ($requires !== [] && array_is_list($requires))) {
            throw InvalidModuleManifest::at($source, '"requires" must be an object of module name => version constraint');
        }

        $result = [];

        foreach ($requires as $module => $constraint) {
            if (! is_string($module) || preg_match(self::NAME_PATTERN, $module) !== 1) {
                throw InvalidModuleManifest::at($source, '"requires" contains an invalid module name');
            }

            if ($module === $name) {
                throw InvalidModuleManifest::at($source, 'a module cannot require itself');
            }

            if (! is_string($constraint) || trim($constraint) === '') {
                throw InvalidModuleManifest::at($source, sprintf('"requires.%s" must be a version constraint string', $module));
            }

            $result[$module] = $constraint;
        }

        return $result;
    }

    /**
     * @param  array<mixed>  $data
     * @return list<string>
     */
    private static function stringList(array $data, string $key, string $source): array
    {
        $value = $data[$key] ?? [];

        if (! is_array($value) || ! array_is_list($value)) {
            throw InvalidModuleManifest::at($source, sprintf('"%s" must be a list of strings', $key));
        }

        $items = [];

        foreach ($value as $item) {
            if (! is_string($item) || $item === '') {
                throw InvalidModuleManifest::at($source, sprintf('"%s" must be a list of non-empty strings', $key));
            }

            $items[] = $item;
        }

        if (count($items) !== count(array_unique($items))) {
            throw InvalidModuleManifest::at($source, sprintf('"%s" contains duplicates', $key));
        }

        return $items;
    }

    /**
     * @param  array<mixed>  $data
     */
    private static function moduleFile(array $data, string $key, string $path, string $source): ?string
    {
        $value = $data[$key] ?? null;

        if ($value === null) {
            return null;
        }

        if (! is_string($value) || $value === '' || str_contains($value, '..') || str_starts_with($value, '/')) {
            throw InvalidModuleManifest::at($source, sprintf('"%s" must be a relative file path inside the module', $key));
        }

        if (! is_file($path.DIRECTORY_SEPARATOR.$value)) {
            throw InvalidModuleManifest::at($source, sprintf('"%s" points to a missing file [%s]', $key, $value));
        }

        return $value;
    }

    /**
     * @param  array<mixed>  $data
     * @return list<class-string<ServiceProvider>>
     */
    private static function providers(array $data, string $source): array
    {
        $providers = [];

        foreach (self::stringList($data, 'providers', $source) as $provider) {
            if (! class_exists($provider)) {
                throw InvalidModuleManifest::at($source, sprintf('provider [%s] does not exist', $provider));
            }

            if (! is_subclass_of($provider, ServiceProvider::class)) {
                throw InvalidModuleManifest::at($source, sprintf('provider [%s] must extend %s', $provider, ServiceProvider::class));
            }

            $providers[] = $provider;
        }

        return $providers;
    }
}
