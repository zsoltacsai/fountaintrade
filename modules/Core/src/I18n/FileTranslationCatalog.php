<?php

declare(strict_types=1);

namespace FountainTrade\Core\I18n;

use FountainTrade\Core\Contracts\I18n\LocaleRegistry;
use FountainTrade\Core\Contracts\I18n\TranslationAuditResult;
use FountainTrade\Core\Contracts\I18n\TranslationCatalog;
use JsonException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final readonly class FileTranslationCatalog implements TranslationCatalog
{
    /** @var list<string> */
    private array $scanPaths;

    /**
     * @param  list<string>|null  $scanPaths
     */
    public function __construct(
        private LocaleRegistry $locales,
        private ?string $rootLangPath = null,
        private ?string $modulesPath = null,
        ?array $scanPaths = null,
    ) {
        $this->scanPaths = $scanPaths ?? [
            base_path('app'),
            base_path('routes'),
            base_path('resources'),
        ];
    }

    public function messagesForLocale(string $locale): array
    {
        $this->locales->get($locale);

        $messages = [];
        $langRoot = $this->langRoot();

        $rootJson = $langRoot.DIRECTORY_SEPARATOR.$locale.'.json';

        if (is_file($rootJson)) {
            $messages = [...$messages, ...$this->loadJsonFile($rootJson)];
        }

        $rootPhpDir = $langRoot.DIRECTORY_SEPARATOR.$locale;

        if (is_dir($rootPhpDir)) {
            $messages = [...$messages, ...$this->loadPhpDirectory($rootPhpDir)];
        }

        foreach ($this->moduleDirectories() as $moduleDir) {
            $namespace = $this->moduleNamespace($moduleDir);
            $moduleLangDir = $moduleDir.DIRECTORY_SEPARATOR.'lang';

            $moduleJson = $moduleLangDir.DIRECTORY_SEPARATOR.$locale.'.json';

            if (is_file($moduleJson)) {
                foreach ($this->loadJsonFile($moduleJson) as $key => $value) {
                    $messages[$namespace.'::'.$key] = $value;
                }
            }

            $modulePhpDir = $moduleLangDir.DIRECTORY_SEPARATOR.$locale;

            if (is_dir($modulePhpDir)) {
                foreach ($this->loadPhpDirectory($modulePhpDir) as $key => $value) {
                    $messages[$namespace.'::'.$key] = $value;
                }
            }
        }

        ksort($messages);

        return $messages;
    }

    public function audit(array $locales = []): TranslationAuditResult
    {
        $targetLocales = $locales !== [] ? $locales : $this->locales->supportedCodes();

        $catalogs = [];
        $allKeys = [];

        foreach ($targetLocales as $locale) {
            $messages = $this->messagesForLocale($locale);
            $catalogs[$locale] = $messages;

            foreach (array_keys($messages) as $key) {
                $allKeys[$key] = true;
            }
        }

        $referencedKeys = $this->referencedKeys();

        foreach ($referencedKeys as $key) {
            $allKeys[$key] = true;
        }

        $sortedAllKeys = array_keys($allKeys);
        sort($sortedAllKeys);

        $missingByLocale = [];

        foreach ($targetLocales as $locale) {
            $missing = [];

            foreach ($sortedAllKeys as $key) {
                if (! array_key_exists($key, $catalogs[$locale])) {
                    $missing[] = $key;
                }
            }

            $missingByLocale[$locale] = $missing;
        }

        $untranslatedReferences = [];

        foreach ($referencedKeys as $key) {
            foreach ($targetLocales as $locale) {
                if (! array_key_exists($key, $catalogs[$locale])) {
                    $untranslatedReferences[] = $key;

                    break;
                }
            }
        }

        sort($untranslatedReferences);

        return new TranslationAuditResult(
            locales: $targetLocales,
            totalKeys: count($sortedAllKeys),
            missingByLocale: $missingByLocale,
            untranslatedReferences: array_values(array_unique($untranslatedReferences)),
        );
    }

    private function langRoot(): string
    {
        return $this->rootLangPath ?? base_path('lang');
    }

    /**
     * @return list<string>
     */
    private function moduleDirectories(): array
    {
        $root = $this->modulesPath ?? base_path('modules');

        if (! is_dir($root)) {
            return [];
        }

        $directories = glob($root.DIRECTORY_SEPARATOR.'*', GLOB_ONLYDIR) ?: [];
        sort($directories);

        return $directories;
    }

    private function moduleNamespace(string $moduleDir): string
    {
        $manifest = $moduleDir.DIRECTORY_SEPARATOR.'module.json';

        if (is_file($manifest)) {
            try {
                $decoded = json_decode((string) file_get_contents($manifest), true, 16, JSON_THROW_ON_ERROR);

                if (is_array($decoded) && is_string($decoded['name'] ?? null) && $decoded['name'] !== '') {
                    return $decoded['name'];
                }
            } catch (JsonException) {
            }
        }

        return strtolower(basename($moduleDir));
    }

    /**
     * @return array<string, string>
     */
    private function loadJsonFile(string $file): array
    {
        $decoded = json_decode((string) file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);

        if (! is_array($decoded)) {
            return [];
        }

        return $this->flattenMessages($decoded);
    }

    /**
     * @return array<string, string>
     */
    private function loadPhpDirectory(string $directory): array
    {
        $messages = [];
        $baseLength = strlen(rtrim($directory, DIRECTORY_SEPARATOR)) + 1;

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr($file->getPathname(), $baseLength);
            $withoutExtension = substr(str_replace(['\\', '/'], '.', $relative), 0, -4);

            $loaded = require $file->getPathname();

            if (! is_array($loaded)) {
                continue;
            }

            foreach ($this->flattenMessages($loaded, $withoutExtension) as $key => $value) {
                $messages[$key] = $value;
            }
        }

        return $messages;
    }

    /**
     * @param  array<mixed>  $items
     * @return array<string, string>
     */
    private function flattenMessages(array $items, string $prefix = ''): array
    {
        $result = [];

        foreach ($items as $key => $value) {
            $fullKey = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            if (is_array($value)) {
                foreach ($this->flattenMessages($value, $fullKey) as $nestedKey => $nestedValue) {
                    $result[$nestedKey] = $nestedValue;
                }

                continue;
            }

            if (is_scalar($value)) {
                $result[$fullKey] = (string) $value;
            }
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    private function referencedKeys(): array
    {
        $keys = [];
        $directories = $this->scanPaths;

        foreach ($this->moduleDirectories() as $moduleDir) {
            foreach (['src', 'routes', 'resources'] as $subdir) {
                $candidate = $moduleDir.DIRECTORY_SEPARATOR.$subdir;

                if (is_dir($candidate)) {
                    $directories[] = $candidate;
                }
            }
        }

        foreach ($directories as $directory) {
            if (! is_dir($directory)) {
                continue;
            }

            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if (! $file->isFile()) {
                    continue;
                }

                $path = str_replace('\\', '/', $file->getPathname());

                if (str_contains($path, '/vendor/') || str_contains($path, '/node_modules/') || str_contains($path, '/resources/js/actions/') || str_contains($path, '/resources/js/routes/') || str_contains($path, '/resources/js/wayfinder/')) {
                    continue;
                }

                $extension = $file->getExtension();

                if (! in_array($extension, ['php', 'vue', 'ts'], true)) {
                    continue;
                }

                $contents = (string) file_get_contents($file->getPathname());

                if ($extension === 'php') {
                    foreach ($this->extractPhpKeys($contents) as $key) {
                        $keys[$key] = true;
                    }
                } else {
                    foreach ($this->extractJsKeys($contents) as $key) {
                        $keys[$key] = true;
                    }
                }
            }
        }

        $list = array_keys($keys);
        sort($list);

        return $list;
    }

    /**
     * @return list<string>
     */
    private function extractPhpKeys(string $contents): array
    {
        preg_match_all('/(?<![A-Za-z0-9_>])(?:__|trans|trans_choice|@lang)\(\s*([\'"])([A-Za-z0-9_.-]+(?:::[A-Za-z0-9_.-]+)?)\1/', $contents, $matches);

        return $this->filterStructuredKeys($matches[2]);
    }

    /**
     * @return list<string>
     */
    private function extractJsKeys(string $contents): array
    {
        preg_match_all('/(?<![A-Za-z0-9_$.])t\(\s*([\'"])([A-Za-z0-9_.-]+(?:::[A-Za-z0-9_.-]+)?)\1/', $contents, $matches);

        return $this->filterStructuredKeys($matches[2]);
    }

    /**
     * @param  list<string>  $candidates
     * @return list<string>
     */
    private function filterStructuredKeys(array $candidates): array
    {
        $filtered = [];

        foreach ($candidates as $candidate) {
            if (str_contains($candidate, '.') || str_contains($candidate, '::')) {
                $filtered[] = $candidate;
            }
        }

        return $filtered;
    }
}
