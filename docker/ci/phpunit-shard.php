<?php

declare(strict_types=1);

const SHARD_USAGE = <<<'TEXT'
Usage: php docker/ci/phpunit-shard.php --shard=I/N [--root=DIR] [--config=phpunit.xml] [--out=FILE] [--list]
       php docker/ci/phpunit-shard.php --verify=N [--root=DIR] [--config=phpunit.xml]

Splits the test files of a PHPUnit configuration into N disjoint shards (the shard of a file
is crc32(relative path) modulo N) and writes a configuration that runs only shard I of N.

  --shard=I/N     the shard to write (1-based)
  --root=DIR      the project root (default: the current directory)
  --config=FILE   the PHPUnit configuration inside the root (default: phpunit.xml)
  --out=FILE      the generated configuration, a file name inside the root
                  (default: phpunit.shard-I.xml)
  --list          print the shard's test files instead of writing a configuration
  --verify=N      check that the N shards are disjoint and together cover every test file
TEXT;

/**
 * @param  list<string>  $arguments
 * @return array<string, string|true>
 */
function shardOptions(array $arguments): array
{
    $options = [];

    foreach ($arguments as $argument) {
        if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $argument, $matches) !== 1) {
            throw new InvalidArgumentException("Unknown argument: {$argument}");
        }

        $options[$matches[1]] = $matches[2] ?? true;
    }

    return $options;
}

function relativePath(string $root, string $path): string
{
    return ltrim(str_replace('\\', '/', substr($path, strlen($root))), '/');
}

/**
 * @return list<string>
 */
function expandedPaths(string $root, string $pattern): array
{
    $matches = glob($root.'/'.$pattern, GLOB_NOSORT) ?: [];

    return array_map(static fn (string $match): string => relativePath($root, $match), $matches);
}

/**
 * @return list<string>
 */
function discoverTestFiles(string $root, string $configuration): array
{
    $document = new DOMDocument;

    if (! @$document->load($root.'/'.$configuration)) {
        throw new RuntimeException("Cannot read {$configuration} in {$root}");
    }

    $xpath = new DOMXPath($document);
    $files = [];
    $excluded = [];

    foreach ($xpath->query('/phpunit/testsuites/testsuite') ?: [] as $suite) {
        foreach ($xpath->query('directory', $suite) ?: [] as $directory) {
            $prefix = $directory->getAttribute('prefix');
            $suffix = $directory->hasAttribute('suffix') ? $directory->getAttribute('suffix') : 'Test.php';

            foreach (expandedPaths($root, trim($directory->textContent)) as $relative) {
                if (! is_dir($root.'/'.$relative)) {
                    continue;
                }

                $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$relative, FilesystemIterator::SKIP_DOTS));

                foreach ($iterator as $file) {
                    $name = $file->getFilename();

                    if ($file->isFile() && str_starts_with($name, $prefix) && str_ends_with($name, $suffix)) {
                        $files[relativePath($root, $file->getPathname())] = true;
                    }
                }
            }
        }

        foreach ($xpath->query('file', $suite) ?: [] as $file) {
            foreach (expandedPaths($root, trim($file->textContent)) as $relative) {
                if (is_file($root.'/'.$relative)) {
                    $files[$relative] = true;
                }
            }
        }

        foreach ($xpath->query('exclude', $suite) ?: [] as $exclude) {
            foreach (expandedPaths($root, trim($exclude->textContent)) as $relative) {
                $excluded[] = rtrim($relative, '/');
            }
        }
    }

    $paths = array_filter(
        array_keys($files),
        static function (string $path) use ($excluded): bool {
            foreach ($excluded as $prefix) {
                if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                    return false;
                }
            }

            return true;
        },
    );

    sort($paths);

    return array_values($paths);
}

function shardOf(string $path, int $count): int
{
    return crc32($path) % $count + 1;
}

/**
 * @param  list<string>  $files
 * @return list<string>
 */
function filesOfShard(array $files, int $index, int $count): array
{
    return array_values(array_filter($files, static fn (string $path): bool => shardOf($path, $count) === $index));
}

/**
 * @param  list<string>  $files
 */
function writeShardConfiguration(string $root, string $configuration, string $out, array $files, int $index, int $count): void
{
    $document = new DOMDocument;
    $document->preserveWhiteSpace = false;
    $document->formatOutput = true;
    $document->load($root.'/'.$configuration);

    $xpath = new DOMXPath($document);
    $suites = $xpath->query('/phpunit/testsuites')->item(0);

    if (! $suites instanceof DOMElement) {
        throw new RuntimeException("{$configuration} has no <testsuites>");
    }

    while ($suites->firstChild !== null) {
        $suites->removeChild($suites->firstChild);
    }

    $suite = $document->createElement('testsuite');
    $suite->setAttribute('name', "Shard {$index} of {$count}");

    foreach ($files as $path) {
        $suite->appendChild($document->createElement('file', htmlspecialchars($path, ENT_XML1)));
    }

    $suites->appendChild($suite);
    $document->save($root.'/'.$out);
}

function verifyShards(string $root, string $configuration, int $count): int
{
    $files = discoverTestFiles($root, $configuration);
    $seen = [];

    for ($index = 1; $index <= $count; $index++) {
        $shard = filesOfShard($files, $index, $count);

        if ($shard === []) {
            fwrite(STDERR, "Shard {$index} of {$count} is empty\n");

            return 1;
        }

        foreach ($shard as $path) {
            if (isset($seen[$path])) {
                fwrite(STDERR, "{$path} is in more than one shard\n");

                return 1;
            }

            $seen[$path] = $index;
        }

        echo "shard {$index}/{$count}: ".count($shard)." files\n";
    }

    if (count($seen) !== count($files)) {
        fwrite(STDERR, 'The shards cover '.count($seen).' of '.count($files)." test files\n");

        return 1;
    }

    echo 'verified: '.count($files)." test files, each in exactly one of {$count} shards\n";

    return 0;
}

/**
 * @param  list<string>  $arguments
 */
function runShard(array $arguments): int
{
    $options = shardOptions(array_slice($arguments, 1));

    if (isset($options['help'])) {
        echo SHARD_USAGE."\n";

        return 0;
    }

    $root = rtrim(str_replace('\\', '/', (string) ($options['root'] ?? getcwd())), '/');
    $configuration = (string) ($options['config'] ?? 'phpunit.xml');

    if (isset($options['verify'])) {
        $count = (int) $options['verify'];

        return $count > 0 ? verifyShards($root, $configuration, $count) : 2;
    }

    if (preg_match('#^([1-9][0-9]*)/([1-9][0-9]*)$#', (string) ($options['shard'] ?? ''), $matches) !== 1 || (int) $matches[1] > (int) $matches[2]) {
        fwrite(STDERR, SHARD_USAGE."\n");

        return 2;
    }

    [$index, $count] = [(int) $matches[1], (int) $matches[2]];
    $files = discoverTestFiles($root, $configuration);
    $shard = filesOfShard($files, $index, $count);

    if ($shard === []) {
        fwrite(STDERR, "Shard {$index}/{$count} has no test files (of ".count($files).")\n");

        return 3;
    }

    if (isset($options['list'])) {
        echo implode("\n", $shard)."\n";

        return 0;
    }

    $out = (string) ($options['out'] ?? "phpunit.shard-{$index}.xml");

    if ($out !== basename($out)) {
        fwrite(STDERR, "--out must be a file name inside the root, got {$out}\n");

        return 2;
    }

    writeShardConfiguration($root, $configuration, $out, $shard, $index, $count);
    echo "shard {$index}/{$count}: ".count($shard).' of '.count($files)." test files -> {$out}\n";

    return 0;
}

try {
    exit(runShard($argv));
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage()."\n");

    exit(2);
}
