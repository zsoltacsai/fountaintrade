<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Authorization;

use App\Modules\ModuleManager;
use FountainTrade\Core\Authorization\InvalidPermissionDeclaration;
use FountainTrade\Core\Authorization\PermissionCatalog;
use FountainTrade\Core\Providers\CoreServiceProvider;
use Illuminate\Filesystem\Filesystem;
use Tests\TestCase;

final class PermissionDeclarationBootTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ft-permission-boot-'.bin2hex(random_bytes(6));
        mkdir($this->root.'/Pos', 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_an_invalid_default_grant_stops_the_core_boot(): void
    {
        $this->writeManifest(['pos.sales.create' => ['roles' => ['accountant']]]);
        $this->app->instance(PermissionCatalog::class, new PermissionCatalog(new ModuleManager($this->root)));

        $this->expectException(InvalidPermissionDeclaration::class);
        $this->expectExceptionMessage('read-only role [accountant]');

        $provider = $this->app->getProvider(CoreServiceProvider::class);
        $this->assertInstanceOf(CoreServiceProvider::class, $provider);
        $provider->boot();
    }

    public function test_a_valid_declaration_boots(): void
    {
        $this->writeManifest(['pos.sales.view' => ['roles' => ['accountant', 'cashier']]]);
        $catalog = new PermissionCatalog(new ModuleManager($this->root));

        $this->assertSame(['pos.sales.view'], $catalog->names());
    }

    /**
     * @param  array<string, array<string, mixed>>  $permissions
     */
    private function writeManifest(array $permissions): void
    {
        file_put_contents($this->root.'/Pos/module.json', json_encode([
            'name' => 'pos',
            'version' => '2.0.0',
            'permissions' => $permissions,
        ], JSON_THROW_ON_ERROR));
    }
}
