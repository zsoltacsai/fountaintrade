<?php

declare(strict_types=1);

namespace Tests\Unit\Ci;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class ExecutionTimeLimitTest extends TestCase
{
    private const string LIMIT_CALL = '/\bset_time_limit\s*\(|\bini_set\s*\(\s*[\'"]max_execution_time[\'"]/';

    public function test_the_test_configuration_disables_the_execution_time_limit(): void
    {
        $configuration = (string) file_get_contents(dirname(__DIR__, 3).'/phpunit.xml');

        $this->assertMatchesRegularExpression('#<ini name="max_execution_time" value="0"\s*/>#', $configuration);
    }

    public function test_no_application_code_sets_a_time_limit_that_would_outlive_its_test(): void
    {
        $offenders = [];

        foreach ($this->sourceFiles() as $path => $source) {
            if (preg_match(self::LIMIT_CALL, $source) === 1 && ! str_contains($source, 'PHP_SAPI')) {
                $offenders[] = $path;
            }
        }

        $this->assertSame([], $offenders, 'set_time_limit() restarts the limit for the rest of the process; a test that reaches it in-process makes every later test of the shard time out. Guard it with PHP_SAPI.');
    }

    /**
     * @return iterable<string, string>
     */
    private function sourceFiles(): iterable
    {
        $root = dirname(__DIR__, 3);
        $directories = array_merge(
            [$root.'/app', $root.'/loadtest/src'],
            glob($root.'/modules/*/src', GLOB_ONLYDIR) ?: [],
        );

        foreach ($directories as $directory) {
            if (! is_dir($directory)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    yield substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1) => (string) file_get_contents($file->getPathname());
                }
            }
        }
    }
}
