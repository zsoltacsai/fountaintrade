<?php

declare(strict_types=1);

namespace Tests\Unit\Ci;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\Process;

final class PhpunitShardTest extends TestCase
{
    private string $fixture;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixture = sys_get_temp_dir().'/ft-shard-'.bin2hex(random_bytes(6));
        mkdir($this->fixture.'/tests/Unit', 0777, true);
        mkdir($this->fixture.'/tests/Feature/Nested', 0777, true);
        mkdir($this->fixture.'/modules/Alpha/tests', 0777, true);
        mkdir($this->fixture.'/modules/Beta/tests', 0777, true);
        mkdir($this->fixture.'/tests/Skipped', 0777, true);

        foreach ([
            'tests/Unit/AlphaTest.php', 'tests/Unit/BetaTest.php', 'tests/Unit/Helper.php',
            'tests/Feature/GammaTest.php', 'tests/Feature/Nested/DeltaTest.php', 'tests/Feature/Nested/EpsilonTest.php',
            'modules/Alpha/tests/OneTest.php', 'modules/Beta/tests/TwoTest.php', 'modules/Beta/tests/ThreeTest.php',
            'tests/Skipped/IgnoredTest.php', 'tests/Single.php',
        ] as $path) {
            file_put_contents($this->fixture.'/'.$path, '<?php');
        }

        file_put_contents($this->fixture.'/phpunit.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<phpunit bootstrap="vendor/autoload.php" colors="true">
    <testsuites>
        <testsuite name="Unit">
            <directory>tests/Unit</directory>
        </testsuite>
        <testsuite name="Feature">
            <directory>tests/Feature</directory>
            <directory>tests/Skipped</directory>
            <exclude>tests/Skipped</exclude>
        </testsuite>
        <testsuite name="Modules">
            <directory>modules/*/tests</directory>
            <file>tests/Single.php</file>
        </testsuite>
    </testsuites>
    <source>
        <include>
            <directory>app</directory>
        </include>
    </source>
</phpunit>
XML);
    }

    protected function tearDown(): void
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->fixture, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($iterator as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($this->fixture);

        parent::tearDown();
    }

    /**
     * @param  list<string>  $arguments
     */
    private function shard(string $root, array $arguments): Process
    {
        $process = new Process([PHP_BINARY, dirname(__DIR__, 3).'/docker/ci/phpunit-shard.php', '--root='.$root, ...$arguments]);
        $process->run();

        return $process;
    }

    /**
     * @return list<string>
     */
    private function listed(string $root, int $index, int $count): array
    {
        $process = $this->shard($root, ["--shard={$index}/{$count}", '--list']);
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        return array_values(array_filter(explode("\n", trim($process->getOutput()))));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function shardCounts(): iterable
    {
        foreach ([1, 2, 3, 4, 6, 8] as $count) {
            yield "{$count} shards" => [$count];
        }
    }

    #[DataProvider('shardCounts')]
    public function test_the_shards_of_the_real_test_suite_cover_every_file_exactly_once(int $count): void
    {
        $process = $this->shard(dirname(__DIR__, 3), ["--verify={$count}"]);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        $this->assertStringContainsString("each in exactly one of {$count} shards", $process->getOutput());
    }

    public function test_the_shards_are_disjoint_and_follow_the_phpunit_discovery_rules(): void
    {
        $expected = [
            'modules/Alpha/tests/OneTest.php', 'modules/Beta/tests/ThreeTest.php', 'modules/Beta/tests/TwoTest.php',
            'tests/Feature/GammaTest.php', 'tests/Feature/Nested/DeltaTest.php', 'tests/Feature/Nested/EpsilonTest.php',
            'tests/Single.php', 'tests/Unit/AlphaTest.php', 'tests/Unit/BetaTest.php',
        ];

        $all = [];

        foreach ([1, 2] as $index) {
            $all = [...$all, ...$this->listed($this->fixture, $index, 2)];
        }

        sort($all);

        $this->assertSame($expected, $all);
    }

    public function test_the_generated_configuration_keeps_the_rest_of_the_configuration_and_lists_the_shard_files(): void
    {
        $process = $this->shard($this->fixture, ['--shard=1/2', '--out=phpunit.shard.xml']);

        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        $document = simplexml_load_file($this->fixture.'/phpunit.shard.xml');
        $this->assertNotFalse($document);
        $this->assertSame('vendor/autoload.php', (string) $document['bootstrap']);
        $this->assertCount(1, $document->testsuites->testsuite);
        $this->assertSame('app', (string) $document->source->include->directory);

        $files = array_map('strval', iterator_to_array($document->testsuites->testsuite->file, false));
        $this->assertSame($this->listed($this->fixture, 1, 2), $files);
    }

    public function test_an_empty_shard_is_an_error(): void
    {
        $empty = 0;

        foreach (range(1, 40) as $index) {
            $process = $this->shard($this->fixture, ["--shard={$index}/40", '--list']);
            $empty += $process->getExitCode() === 3 ? 1 : 0;
        }

        $this->assertGreaterThan(0, $empty);
        $this->assertSame(1, $this->shard($this->fixture, ['--verify=40'])->getExitCode());
    }

    public function test_the_output_file_must_stay_inside_the_root(): void
    {
        $process = $this->shard($this->fixture, ['--shard=1/2', '--out=../outside.xml']);

        $this->assertSame(2, $process->getExitCode());
        $this->assertFileDoesNotExist(dirname($this->fixture).'/outside.xml');
    }

    public function test_every_documentation_file_a_test_reads_is_excluded_from_the_documentation_only_skip(): void
    {
        $root = dirname(__DIR__, 3);
        $referenced = [];

        foreach ([$root.'/tests', ...glob($root.'/modules/*/tests') ?: [], $root.'/loadtest/tests'] as $directory) {
            if (! is_dir($directory)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php' || $file->getRealPath() === __FILE__) {
                    continue;
                }

                preg_match_all('#\b(docs/[A-Za-z0-9_./-]*[A-Za-z0-9_]|(?:AGENTS|CLAUDE|README|CHANGELOG)\.md)#', (string) file_get_contents($file->getPathname()), $matches);

                foreach ($matches[1] as $path) {
                    $referenced[$path] = $file->getFilename();
                }
            }
        }

        foreach ($referenced as $path => $reader) {
            $process = new Process(['bash', $root.'/scripts/ci-plan.sh', '--docs-path', $path]);
            $process->run();

            $this->assertSame(1, $process->getExitCode(), "{$reader} reads {$path}, but a change to it would count as documentation-only and skip the tests; add it to test_read_patterns in scripts/ci-plan.sh");
        }

        $this->assertNotEmpty($referenced);
    }
}
