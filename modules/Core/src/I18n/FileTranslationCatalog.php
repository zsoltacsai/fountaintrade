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
    public const string LOCALE_NAME_KEY = 'locale.%s';

    /** @var array<string, non-empty-string> */
    private const array FORMAL_ADDRESS = [
        'hu' => '/(?<!\pL)(?:Ön|Önnek|Önt|Öntől|Önnel|Önök|kérjük|adja meg|adjon|kattintson|próbálja|erősítse|jelentkezzen|olvassa be|válasszon|írjon|folytassa|másolja|tárolja|várjon|csatlakozzon|járjon el|használjon|üdvözöljük|elfelejtette)(?!\pL)/iu',
    ];

    private const string STRUCTURED_KEY = '/^[A-Za-z0-9_-]+(?:::[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*|(?:\.[A-Za-z0-9_-]+)+)$/';

    private const string GENERATED_SOURCES = '#/(?:vendor|node_modules)/|/resources/js/(?:actions|routes|wayfinder)/#';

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
            $catalogs[$locale] = $this->messagesForLocale($locale);

            foreach (array_keys($catalogs[$locale]) as $key) {
                $allKeys[$key] = true;
            }
        }

        $sources = $this->scanSources();
        $requiredKeys = [...$sources['references'], ...$this->localeNameKeys()];

        foreach ($requiredKeys as $key) {
            $allKeys[$key] = true;
        }

        $sortedAllKeys = array_map(strval(...), array_keys($allKeys));
        sort($sortedAllKeys);

        $missingByLocale = [];
        $emptyByLocale = [];

        foreach ($targetLocales as $locale) {
            $missingByLocale[$locale] = array_values(array_filter(
                $sortedAllKeys,
                static fn (string $key): bool => ! array_key_exists($key, $catalogs[$locale]),
            ));
            $emptyByLocale[$locale] = array_values(array_filter(
                $sortedAllKeys,
                static fn (string $key): bool => array_key_exists($key, $catalogs[$locale]) && trim($catalogs[$locale][$key]) === '',
            ));
        }

        $untranslatedReferences = array_values(array_unique(array_filter(
            $requiredKeys,
            static function (string $key) use ($catalogs): bool {
                foreach ($catalogs as $messages) {
                    if (! array_key_exists($key, $messages)) {
                        return true;
                    }
                }

                return false;
            },
        )));
        sort($untranslatedReferences);

        return new TranslationAuditResult(
            locales: $targetLocales,
            totalKeys: count($sortedAllKeys),
            missingByLocale: $missingByLocale,
            untranslatedReferences: $untranslatedReferences,
            emptyByLocale: $emptyByLocale,
            placeholderMismatches: $this->placeholderMismatches($sortedAllKeys, $catalogs),
            formalAddressByLocale: $this->formalAddress($catalogs),
            unusedKeys: $this->unusedKeys($sortedAllKeys, $sources, $this->frameworkKeys($targetLocales)),
        );
    }

    /**
     * @param  array<string, array<string, string>>  $catalogs
     * @return array<string, list<string>>
     */
    private function formalAddress(array $catalogs): array
    {
        $found = [];

        foreach ($catalogs as $locale => $messages) {
            $pattern = self::FORMAL_ADDRESS[$locale] ?? null;

            if ($pattern === null) {
                continue;
            }

            $keys = array_keys(array_filter($messages, static fn (string $message): bool => preg_match($pattern, $message) === 1));

            if ($keys !== []) {
                $found[$locale] = array_map(strval(...), $keys);
            }
        }

        return $found;
    }

    /**
     * @return list<string>
     */
    private function localeNameKeys(): array
    {
        return array_map(
            static fn (string $code): string => sprintf(self::LOCALE_NAME_KEY, $code),
            $this->locales->supportedCodes(),
        );
    }

    /**
     * @param  list<string>  $keys
     * @param  array<string, array<string, string>>  $catalogs
     * @return array<string, array<string, list<string>>>
     */
    private function placeholderMismatches(array $keys, array $catalogs): array
    {
        $mismatches = [];

        foreach ($keys as $key) {
            $byLocale = [];

            foreach ($catalogs as $locale => $messages) {
                if (array_key_exists($key, $messages)) {
                    $byLocale[$locale] = $this->placeholders($messages[$key]);
                }
            }

            if (count(array_unique(array_map(static fn (array $names): string => implode(',', $names), $byLocale))) > 1) {
                $mismatches[$key] = $byLocale;
            }
        }

        return $mismatches;
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $message): array
    {
        preg_match_all('/:([A-Za-z_][A-Za-z0-9_]*)|\{([A-Za-z_][A-Za-z0-9_]*)\}/', $message, $matches);

        $names = array_values(array_unique(array_filter(
            [...$matches[1], ...$matches[2]],
            static fn (string $name): bool => $name !== '',
        )));
        sort($names);

        return $names;
    }

    /**
     * @param  list<string>  $keys
     * @param  array{references: list<string>, literals: array<string, true>, patterns: list<string>}  $sources
     * @param  array<string, true>  $frameworkKeys
     * @return list<string>
     */
    private function unusedKeys(array $keys, array $sources, array $frameworkKeys): array
    {
        $used = array_fill_keys([...$sources['references'], ...$this->localeNameKeys()], true) + $frameworkKeys;
        $unused = [];

        foreach ($keys as $key) {
            if (! $this->isStructuredKey($key) || isset($used[$key]) || isset($sources['literals'][$key])) {
                continue;
            }

            foreach ($sources['patterns'] as $pattern) {
                if (preg_match($pattern, $key) === 1) {
                    continue 2;
                }
            }

            $unused[] = $key;
        }

        return $unused;
    }

    /**
     * @param  list<string>  $locales
     * @return array<string, true>
     */
    private function frameworkKeys(array $locales): array
    {
        $keys = [];

        foreach ($locales as $locale) {
            $directory = $this->langRoot().DIRECTORY_SEPARATOR.$locale;

            if (is_dir($directory)) {
                $keys += array_fill_keys(array_keys($this->loadPhpDirectory($directory)), true);
            }
        }

        return $keys;
    }

    private function isStructuredKey(string $key): bool
    {
        return preg_match(self::STRUCTURED_KEY, $key) === 1;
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
     * @return array{references: list<string>, literals: array<string, true>, patterns: list<string>}
     */
    private function scanSources(): array
    {
        $references = [];
        $literals = [];
        $patterns = [];

        foreach ($this->sourceFiles() as $path => $extension) {
            $contents = (string) file_get_contents($path);

            $callPattern = $extension === 'php'
                ? '/(?<![A-Za-z0-9_>])(?:__|trans|trans_choice|@lang)\(\s*([\'"])([^\'"\s]+)\1/'
                : '/(?<![A-Za-z0-9_$.])t\(\s*([\'"])([^\'"\s]+)\1/';

            preg_match_all($callPattern, $contents, $calls);

            foreach ($calls[2] as $key) {
                if ($this->isStructuredKey($key)) {
                    $references[$key] = true;
                }
            }

            preg_match_all('/([\'"`])([A-Za-z0-9_.:-]+)\1/', $contents, $strings);

            foreach ($strings[2] as $literal) {
                if ($this->isStructuredKey($literal)) {
                    $literals[$literal] = true;
                }
            }

            if ($extension !== 'php') {
                preg_match_all('/(?<![A-Za-z0-9_$.])t\(\s*`([^`]*\$\{[^`]*)`/', $contents, $templates);

                foreach ($templates[1] as $template) {
                    $parts = preg_split('/\$\{[^}]*\}/', $template) ?: [];
                    $patterns[] = '/^'.implode('.+', array_map(static fn (string $part): string => preg_quote($part, '/'), $parts)).'$/';
                }
            }
        }

        $referenceList = array_map(strval(...), array_keys($references));
        sort($referenceList);

        return [
            'references' => $referenceList,
            'literals' => $literals,
            'patterns' => array_values(array_unique($patterns)),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function sourceFiles(): array
    {
        $directories = $this->scanPaths;

        foreach ($this->moduleDirectories() as $moduleDir) {
            foreach (['src', 'routes', 'resources'] as $subdir) {
                $directories[] = $moduleDir.DIRECTORY_SEPARATOR.$subdir;
            }
        }

        $files = [];

        foreach ($directories as $directory) {
            if (! is_dir($directory)) {
                continue;
            }

            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                $extension = $file->getExtension();

                if (! $file->isFile() || ! in_array($extension, ['php', 'vue', 'ts'], true) || preg_match(self::GENERATED_SOURCES, $path) === 1) {
                    continue;
                }

                $files[$file->getPathname()] = $extension;
            }
        }

        ksort($files);

        return $files;
    }
}
