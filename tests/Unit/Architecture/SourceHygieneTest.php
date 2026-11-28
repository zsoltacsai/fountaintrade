<?php

declare(strict_types=1);

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class SourceHygieneTest extends TestCase
{
    private const array DEBUG_FUNCTIONS = ['dd', 'ddd', 'dump', 'ray', 'var_dump'];

    private const array APPLICATION_PATHS = ['app', 'bootstrap/app.php', 'bootstrap/providers.php', 'config', 'database', 'routes', 'modules', 'loadtest', 'tests'];

    private const array HTTP_LAYER_PATTERNS = ['#^app/Http/#', '#^routes/#', '#^modules/[^/]+/src/Http/#', '#^modules/[^/]+/routes/#', '#^loadtest/routes\.php$#', '#^loadtest/src/Http/#'];

    public function test_debug_helpers_are_not_committed(): void
    {
        $violations = [];

        foreach ($this->phpFiles() as $path => $source) {
            foreach (self::callsIn($source, self::DEBUG_FUNCTIONS, includeMethods: true) as $line) {
                $violations[] = "{$path}:{$line}";
            }
        }

        $this->assertSame([], $violations, 'Debug helpers (dd, dump, ray, var_dump) found.');
    }

    public function test_env_is_only_called_from_config_files(): void
    {
        $violations = [];

        foreach ($this->phpFiles() as $path => $source) {
            if (str_starts_with($path, 'config/')) {
                continue;
            }

            foreach (self::callsIn($source, ['env']) as $line) {
                $violations[] = "{$path}:{$line}";
            }
        }

        $this->assertSame([], $violations, 'env() may only be called in config/; use config() elsewhere.');
    }

    public function test_exception_messages_are_not_used_in_the_http_layer(): void
    {
        $violations = [];

        foreach ($this->phpFiles() as $path => $source) {
            if (! $this->isHttpLayer($path)) {
                continue;
            }

            foreach (self::callsIn($source, ['getMessage'], includeMethods: true, onlyMethods: true) as $line) {
                $violations[] = "{$path}:{$line}";
            }
        }

        $this->assertSame([], $violations, 'Exception messages must not reach HTTP responses; report the exception and return a generic message.');
    }

    /**
     * @return iterable<string, array{string, list<string>, bool, bool, list<int>}>
     */
    public static function snippets(): iterable
    {
        yield 'dd call' => ["<?php\ndd(\$user);", self::DEBUG_FUNCTIONS, true, false, [2]];
        yield 'collection dump' => ["<?php\n\$items->dump();", self::DEBUG_FUNCTIONS, true, false, [2]];
        yield 'namespaced ray' => ["<?php\n\\ray('x');", self::DEBUG_FUNCTIONS, true, false, [2]];
        yield 'dump method declaration' => ["<?php\nclass A { public function dump(): void {} }", self::DEBUG_FUNCTIONS, true, false, []];
        yield 'env call' => ["<?php\n\$key = env('APP_KEY');", ['env'], false, false, [2]];
        yield 'environment method' => ["<?php\n\$this->app->environment('local');", ['env'], false, false, []];
        yield 'static env method' => ["<?php\nFoo::env('x');", ['env'], false, false, []];
        yield 'getMessage in response' => ["<?php\nreturn response()->json(['error' => \$e->getMessage()]);", ['getMessage'], true, true, [2]];
        yield 'getMessage function name' => ["<?php\ngetMessage();", ['getMessage'], true, true, []];
    }

    /**
     * @param  list<string>  $names
     * @param  list<int>  $expectedLines
     */
    #[DataProvider('snippets')]
    public function test_the_scanner_finds_forbidden_calls(string $source, array $names, bool $includeMethods, bool $onlyMethods, array $expectedLines): void
    {
        $this->assertSame($expectedLines, self::callsIn($source, $names, $includeMethods, $onlyMethods));
    }

    /**
     * @param  list<string>  $names
     * @return list<int>
     */
    private static function callsIn(string $source, array $names, bool $includeMethods = false, bool $onlyMethods = false): array
    {
        $tokens = array_values(array_filter(
            \PhpToken::tokenize($source),
            static fn (\PhpToken $token): bool => ! $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]),
        ));
        $lowerNames = array_map(strtolower(...), $names);
        $lines = [];

        foreach ($tokens as $index => $token) {
            if (! $token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) || ! in_array(strtolower(ltrim($token->text, '\\')), $lowerNames, true)) {
                continue;
            }

            if (($tokens[$index + 1] ?? null)?->text !== '(') {
                continue;
            }

            $previous = $tokens[$index - 1] ?? null;
            $isMethod = $previous !== null && $previous->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR]);
            $isDeclarationOrStatic = $previous !== null && ($previous->is([T_FUNCTION, T_DOUBLE_COLON, T_NEW, T_CONST]) || $previous->text === '&');

            if ($isDeclarationOrStatic || ($isMethod && ! $includeMethods) || (! $isMethod && $onlyMethods)) {
                continue;
            }

            $lines[] = $token->line;
        }

        return $lines;
    }

    private function isHttpLayer(string $path): bool
    {
        foreach (self::HTTP_LAYER_PATTERNS as $pattern) {
            if (preg_match($pattern, $path) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return iterable<string, string>
     */
    private function phpFiles(): iterable
    {
        $root = dirname(__DIR__, 3);

        foreach (self::APPLICATION_PATHS as $relative) {
            $path = $root.'/'.$relative;

            if (is_file($path)) {
                yield $relative => (string) file_get_contents($path);

                continue;
            }

            if (! is_dir($path)) {
                continue;
            }

            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                $relativePath = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));

                if ($file->getExtension() !== 'php' || str_contains($relativePath, '/vendor/')) {
                    continue;
                }

                yield $relativePath => (string) file_get_contents($file->getPathname());
            }
        }
    }
}
