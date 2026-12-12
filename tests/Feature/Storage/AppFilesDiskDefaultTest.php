<?php

declare(strict_types=1);

namespace Tests\Feature\Storage;

use Dotenv\Repository\Adapter\ArrayAdapter;
use Dotenv\Repository\RepositoryBuilder;
use Illuminate\Support\Env;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\TestCase;

final class AppFilesDiskDefaultTest extends TestCase
{
    protected function tearDown(): void
    {
        Env::disablePutenv();

        parent::tearDown();
    }

    /**
     * @return array<string, array{array<string, string>, string}>
     */
    public static function environments(): array
    {
        return [
            'nothing set falls back to the local default' => [[], 'local'],
            'the default disk is followed' => [['FILESYSTEM_DISK' => 's3'], 's3'],
            'the explicit setting wins' => [['APP_FILES_DISK' => 's3_target', 'FILESYSTEM_DISK' => 'local'], 's3_target'],
        ];
    }

    /**
     * @param  array<string, string>  $environment
     */
    #[DataProvider('environments')]
    public function test_the_application_files_disk_defaults_to_the_filesystem_disk(array $environment, string $expected): void
    {
        $repository = RepositoryBuilder::createWithNoAdapters()->addAdapter(ArrayAdapter::class)->make();

        foreach ($environment as $name => $value) {
            $repository->set($name, $value);
        }

        (new ReflectionProperty(Env::class, 'repository'))->setValue(null, $repository);

        $this->assertSame($expected, (require config_path('filesystems.php'))['app_files']);
    }
}
