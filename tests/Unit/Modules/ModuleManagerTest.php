<?php

declare(strict_types=1);

namespace Tests\Unit\Modules;

use App\Modules\InvalidModuleManifest;
use App\Modules\ModuleManager;
use FountainTrade\Core\Providers\CoreServiceProvider;
use Illuminate\Filesystem\Filesystem;
use OutOfBoundsException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ModuleManagerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ft-modules-'.bin2hex(random_bytes(6));
        mkdir($this->root, 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_missing_modules_directory_yields_no_modules(): void
    {
        $this->assertSame([], (new ModuleManager($this->root.'/missing'))->all());
    }

    public function test_valid_modules_are_loaded_in_dependency_order(): void
    {
        $this->module('Invoicing', [
            'name' => 'invoicing',
            'version' => '2.0.0',
            'requires' => ['core' => '^2.0', 'catalog' => '^2.1'],
            'permissions' => ['invoicing.issue', 'invoicing.storno'],
            'plans' => ['basic', 'marketplace'],
        ]);
        $this->module('Catalog', ['name' => 'catalog', 'version' => '2.1.3', 'requires' => ['core' => '^2.0']]);
        $this->module('Core', [
            'name' => 'core',
            'version' => '2.0.0',
            'providers' => [CoreServiceProvider::class],
        ], composerVersion: '2.0.0');

        $manager = new ModuleManager($this->root);

        $this->assertSame(['core', 'catalog', 'invoicing'], array_keys($manager->all()));
        $this->assertSame([CoreServiceProvider::class], $manager->providers());
        $this->assertSame(['invoicing.issue', 'invoicing.storno'], array_keys($manager->get('invoicing')->permissions));
        $this->assertSame([], $manager->get('invoicing')->permissions['invoicing.issue']->roles);
        $this->assertSame(['basic', 'marketplace'], $manager->get('invoicing')->plans);
    }

    public function test_permissions_can_declare_a_description_and_default_roles(): void
    {
        $this->module('Pos', [
            'name' => 'pos',
            'version' => '2.0.0',
            'permissions' => [
                'pos.sales.create' => ['description' => 'Record a sale.', 'roles' => ['manager', 'cashier']],
                'pos.reports.view' => [],
                'pos.legacy.view' => ['unused_since' => '2.1.0'],
            ],
        ]);

        $permissions = (new ModuleManager($this->root))->get('pos')->permissions;

        $this->assertSame(['pos.sales.create', 'pos.reports.view', 'pos.legacy.view'], array_keys($permissions));
        $this->assertNull($permissions['pos.sales.create']->unusedSince);
        $this->assertFalse($permissions['pos.sales.create']->isRetired());
        $this->assertSame('2.1.0', $permissions['pos.legacy.view']->unusedSince);
        $this->assertTrue($permissions['pos.legacy.view']->isRetired());
        $this->assertSame('pos', $permissions['pos.sales.create']->module);
        $this->assertSame('Record a sale.', $permissions['pos.sales.create']->description);
        $this->assertSame(['manager', 'cashier'], $permissions['pos.sales.create']->roles);
        $this->assertSame([], $permissions['pos.reports.view']->roles);
    }

    public function test_settings_and_navigation_files_are_resolved(): void
    {
        $path = $this->module('Catalog', [
            'name' => 'catalog',
            'version' => '2.0.0',
            'settings' => 'settings.schema.json',
            'navigation' => 'navigation.json',
        ]);
        file_put_contents($path.'/settings.schema.json', '{}');
        file_put_contents($path.'/navigation.json', '[]');

        $catalog = (new ModuleManager($this->root))->get('catalog');

        $this->assertSame('settings.schema.json', $catalog->settings);
        $this->assertSame('navigation.json', $catalog->navigation);
    }

    public function test_feature_flags_are_read_from_the_manifest(): void
    {
        $this->module('Pos', [
            'name' => 'pos',
            'version' => '2.0.0',
            'features' => [
                'pos.sale-sound' => ['description' => 'Sale sound', 'since' => '2.0.0'],
                'pos.offline.sync-v2' => ['description' => 'Second offline sync'],
            ],
        ]);

        $features = (new ModuleManager($this->root))->get('pos')->features;

        $this->assertSame(['pos.sale-sound', 'pos.offline.sync-v2'], array_keys($features));
        $this->assertSame('pos', $features['pos.sale-sound']->module);
        $this->assertSame('Sale sound', $features['pos.sale-sound']->description);
        $this->assertSame('2.0.0', $features['pos.sale-sound']->since);
        $this->assertNull($features['pos.offline.sync-v2']->since);
    }

    public function test_hidden_features_are_flagged_and_listed(): void
    {
        $this->module('Pos', [
            'name' => 'pos',
            'version' => '2.0.0',
            'features' => [
                'pos.sale-sound' => ['description' => 'Sale sound'],
                'pos.back-door' => ['description' => 'Back door', 'hidden' => true],
            ],
        ]);

        $manager = new ModuleManager($this->root);

        $this->assertFalse($manager->get('pos')->features['pos.sale-sound']->hidden);
        $this->assertTrue($manager->get('pos')->features['pos.back-door']->hidden);
        $this->assertSame(['pos.back-door'], $manager->hiddenFeatures());
    }

    public function test_unknown_module_lookup_fails(): void
    {
        $this->expectException(OutOfBoundsException::class);

        (new ModuleManager($this->root))->get('core');
    }

    /**
     * @return iterable<string, array{0: string|array<mixed>, 1: string}>
     */
    public static function invalidManifests(): iterable
    {
        yield 'malformed json' => ['{"name": "core",', 'malformed JSON'];
        yield 'json list root' => ['[1, 2]', 'the root must be a JSON object'];
        yield 'missing name' => [['version' => '2.0.0'], '"name" must be a lowercase kebab-case string'];
        yield 'invalid name' => [['name' => 'Core Module', 'version' => '2.0.0'], '"name" must be a lowercase kebab-case string'];
        yield 'missing version' => [['name' => 'core'], '"version" must be a semantic version'];
        yield 'invalid version' => [['name' => 'core', 'version' => 'v2'], '"version" must be a semantic version'];
        yield 'unknown key' => [['name' => 'core', 'version' => '2.0.0', 'enabled' => true], 'unknown keys: enabled'];
        yield 'requires as list' => [['name' => 'core', 'version' => '2.0.0', 'requires' => ['catalog']], '"requires" must be an object'];
        yield 'requires itself' => [['name' => 'core', 'version' => '2.0.0', 'requires' => ['core' => '^2.0']], 'a module cannot require itself'];
        yield 'permissions not strings' => [['name' => 'core', 'version' => '2.0.0', 'permissions' => [1]], '"permissions" must be a list of non-empty strings'];
        yield 'permissions as a string' => [['name' => 'core', 'version' => '2.0.0', 'permissions' => 'core.members.view'], '"permissions" must be a list of permission names or an object'];
        yield 'duplicate permissions' => [['name' => 'core', 'version' => '2.0.0', 'permissions' => ['core.members.view', 'core.members.view']], '"permissions" contains duplicates'];
        yield 'permission of another module' => [['name' => 'pos', 'version' => '2.0.0', 'permissions' => ['catalog.products.view']], 'permission [catalog.products.view] must start with the module name [pos.]'];
        yield 'permission without a dot' => [['name' => 'pos', 'version' => '2.0.0', 'permissions' => ['pos']], 'invalid permission name [pos]'];
        yield 'permission with uppercase' => [['name' => 'pos', 'version' => '2.0.0', 'permissions' => ['pos.Sales.create']], 'invalid permission name'];
        yield 'permission definition not an object' => [['name' => 'pos', 'version' => '2.0.0', 'permissions' => ['pos.sales.create' => ['manager']]], '"permissions.pos.sales.create" must be an object'];
        yield 'permission with unknown key' => [['name' => 'pos', 'version' => '2.0.0', 'permissions' => ['pos.sales.create' => ['default' => true]]], '"permissions.pos.sales.create" has unknown keys: default'];
        yield 'permission roles not a list' => [['name' => 'pos', 'version' => '2.0.0', 'permissions' => ['pos.sales.create' => ['roles' => 'manager']]], '"permissions.pos.sales.create.roles" must be a list of role names'];
        yield 'permission role not kebab-case' => [['name' => 'pos', 'version' => '2.0.0', 'permissions' => ['pos.sales.create' => ['roles' => ['Manager']]]], '"permissions.pos.sales.create.roles" must contain kebab-case role names'];
        yield 'permission duplicate roles' => [['name' => 'pos', 'version' => '2.0.0', 'permissions' => ['pos.sales.create' => ['roles' => ['cashier', 'cashier']]]], '"permissions.pos.sales.create.roles" contains duplicates'];
        yield 'permission with invalid unused_since' => [['name' => 'pos', 'version' => '2.0.0', 'permissions' => ['pos.sales.create' => ['unused_since' => 'soon']]], '"permissions.pos.sales.create.unused_since" must be a semantic version'];
        yield 'duplicate plans' => [['name' => 'core', 'version' => '2.0.0', 'plans' => ['basic', 'basic']], '"plans" contains duplicates'];
        yield 'missing settings file' => [['name' => 'core', 'version' => '2.0.0', 'settings' => 'settings.schema.json'], '"settings" points to a missing file'];
        yield 'settings outside module' => [['name' => 'core', 'version' => '2.0.0', 'settings' => '../secret.json'], '"settings" must be a relative file path inside the module'];
        yield 'missing provider class' => [['name' => 'core', 'version' => '2.0.0', 'providers' => ['App\\Missing\\Provider']], 'provider [App\\Missing\\Provider] does not exist'];
        yield 'provider not a service provider' => [['name' => 'core', 'version' => '2.0.0', 'providers' => [stdClass::class]], 'must extend'];
        yield 'features as list' => [['name' => 'pos', 'version' => '2.0.0', 'features' => ['pos.sale-sound']], '"features" must be an object'];
        yield 'feature of another module' => [['name' => 'pos', 'version' => '2.0.0', 'features' => ['catalog.bulk-edit' => ['description' => 'x']]], 'must start with the module name [pos.]'];
        yield 'feature without a dot' => [['name' => 'pos', 'version' => '2.0.0', 'features' => ['pos' => ['description' => 'x']]], 'invalid flag name [pos]'];
        yield 'feature with uppercase' => [['name' => 'pos', 'version' => '2.0.0', 'features' => ['pos.SaleSound' => ['description' => 'x']]], 'invalid flag name'];
        yield 'feature without description' => [['name' => 'pos', 'version' => '2.0.0', 'features' => ['pos.sale-sound' => []]], '"features.pos.sale-sound.description" must be a non-empty string'];
        yield 'feature with a default value' => [['name' => 'pos', 'version' => '2.0.0', 'features' => ['pos.sale-sound' => ['description' => 'x', 'default' => true]]], '"features.pos.sale-sound" has unknown keys: default'];
        yield 'feature with invalid since' => [['name' => 'pos', 'version' => '2.0.0', 'features' => ['pos.sale-sound' => ['description' => 'x', 'since' => 'soon']]], '"features.pos.sale-sound.since" must be a semantic version'];
        yield 'feature with a non-boolean hidden' => [['name' => 'pos', 'version' => '2.0.0', 'features' => ['pos.sale-sound' => ['description' => 'x', 'hidden' => 'yes']]], '"features.pos.sale-sound.hidden" must be a boolean'];
    }

    /**
     * @param  string|array<mixed>  $manifest
     */
    #[DataProvider('invalidManifests')]
    public function test_invalid_manifest_is_rejected(string|array $manifest, string $message): void
    {
        $this->module('Core', $manifest);

        $this->expectException(InvalidModuleManifest::class);
        $this->expectExceptionMessage($message);

        (new ModuleManager($this->root))->all();
    }

    public function test_directory_without_manifest_is_rejected(): void
    {
        mkdir($this->root.'/Orphan');

        $this->expectException(InvalidModuleManifest::class);
        $this->expectExceptionMessage('every module directory must contain a module.json');

        (new ModuleManager($this->root))->all();
    }

    public function test_duplicate_module_names_are_rejected(): void
    {
        $this->module('Core', ['name' => 'core', 'version' => '2.0.0']);
        $this->module('CoreCopy', ['name' => 'core', 'version' => '2.0.1']);

        $this->expectException(InvalidModuleManifest::class);
        $this->expectExceptionMessage('module name [core] is already used');

        (new ModuleManager($this->root))->all();
    }

    public function test_missing_dependency_is_rejected(): void
    {
        $this->module('Invoicing', ['name' => 'invoicing', 'version' => '2.0.0', 'requires' => ['core' => '^2.0']]);

        $this->expectException(InvalidModuleManifest::class);
        $this->expectExceptionMessage('required module [core] is not installed');

        (new ModuleManager($this->root))->all();
    }

    public function test_unsatisfied_dependency_version_is_rejected(): void
    {
        $this->module('Core', ['name' => 'core', 'version' => '1.9.0']);
        $this->module('Invoicing', ['name' => 'invoicing', 'version' => '2.0.0', 'requires' => ['core' => '^2.0']]);

        $this->expectException(InvalidModuleManifest::class);
        $this->expectExceptionMessage('requires [core ^2.0] but version 1.9.0 is installed');

        (new ModuleManager($this->root))->all();
    }

    public function test_invalid_dependency_constraint_is_rejected(): void
    {
        $this->module('Core', ['name' => 'core', 'version' => '2.0.0']);
        $this->module('Invoicing', ['name' => 'invoicing', 'version' => '2.0.0', 'requires' => ['core' => 'not a constraint']]);

        $this->expectException(InvalidModuleManifest::class);
        $this->expectExceptionMessage('"requires.core" has an invalid constraint');

        (new ModuleManager($this->root))->all();
    }

    public function test_circular_dependencies_are_rejected(): void
    {
        $this->module('Alpha', ['name' => 'alpha', 'version' => '2.0.0', 'requires' => ['beta' => '^2.0']]);
        $this->module('Beta', ['name' => 'beta', 'version' => '2.0.0', 'requires' => ['alpha' => '^2.0']]);

        $this->expectException(InvalidModuleManifest::class);
        $this->expectExceptionMessage('circular dependency: alpha -> beta -> alpha');

        (new ModuleManager($this->root))->all();
    }

    public function test_composer_version_mismatch_is_rejected(): void
    {
        $this->module('Core', ['name' => 'core', 'version' => '2.0.0'], composerVersion: '2.0.1');

        $this->expectException(InvalidModuleManifest::class);
        $this->expectExceptionMessage('version 2.0.0 does not match composer.json version 2.0.1');

        (new ModuleManager($this->root))->all();
    }

    /**
     * @param  string|array<mixed>  $manifest
     */
    private function module(string $directory, string|array $manifest, ?string $composerVersion = null): string
    {
        $path = $this->root.DIRECTORY_SEPARATOR.$directory;
        mkdir($path, 0777, true);

        file_put_contents(
            $path.'/module.json',
            is_string($manifest) ? $manifest : json_encode($manifest, JSON_THROW_ON_ERROR),
        );

        if ($composerVersion !== null) {
            file_put_contents($path.'/composer.json', json_encode([
                'name' => 'fountaintrade/module-'.strtolower($directory),
                'version' => $composerVersion,
            ], JSON_THROW_ON_ERROR));
        }

        return $path;
    }
}
