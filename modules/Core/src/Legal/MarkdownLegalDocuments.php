<?php

declare(strict_types=1);

namespace FountainTrade\Core\Legal;

use FountainTrade\Core\Contracts\Legal\LegalDocument;
use FountainTrade\Core\Contracts\Legal\LegalDocuments;
use FountainTrade\Core\Contracts\Privacy\ConsentCategory;
use FountainTrade\Core\Contracts\Privacy\CookieRegistry;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Support\Str;

final readonly class MarkdownLegalDocuments implements LegalDocuments
{
    public function __construct(
        private ConfigRepository $config,
        private CookieRegistry $cookies,
        private Translator $translator,
    ) {}

    public function find(string $key, string $locale): ?LegalDocument
    {
        $documents = $this->config->get('legal.documents');

        if (! is_array($documents) || ! isset($documents[$key]) || ! is_array($documents[$key])) {
            return null;
        }

        $definition = $documents[$key];
        $file = $definition['file'] ?? null;

        if (! is_string($file) || $file === '') {
            return null;
        }

        $markdown = $this->markdown($file, $locale);
        $translated = $markdown !== null;

        $markdown ??= $this->markdown($file, $this->defaultLocale());

        if ($markdown === null) {
            return null;
        }

        $html = Str::markdown($this->substitute($markdown, $translated ? $locale : $this->defaultLocale()), [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        [$html, $sections] = $this->withSectionAnchors($html);

        return new LegalDocument(
            key: $key,
            title: $this->title($definition, $locale),
            html: $html,
            version: $this->string('legal.version'),
            updatedAt: $this->string('legal.updated_at'),
            reviewed: (bool) $this->config->get('legal.reviewed', false),
            translated: $translated,
            sections: $sections,
        );
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        $documents = $this->config->get('legal.documents');

        return is_array($documents) ? array_keys($documents) : [];
    }

    private function markdown(string $file, string $locale): ?string
    {
        $path = resource_path('legal/'.$locale.'/'.$file);

        if (! is_file($path)) {
            return null;
        }

        $contents = file_get_contents($path);

        return $contents === false ? null : $contents;
    }

    private function substitute(string $markdown, string $locale): string
    {
        $variables = $this->config->get('legal.variables');
        $variables = is_array($variables) ? $variables : [];

        $variables['cookies.table'] = $this->cookieTable($locale);

        $replacements = [];

        foreach ($variables as $name => $value) {
            $replacements['{{'.$name.'}}'] = is_scalar($value) ? (string) $value : '';
        }

        return strtr($markdown, $replacements);
    }

    private function cookieTable(string $locale): string
    {
        $rows = [
            '| '.$this->translator->get('core::cookies.table.name', [], $locale)
                .' | '.$this->translator->get('core::cookies.table.category', [], $locale)
                .' | '.$this->translator->get('core::cookies.table.purpose', [], $locale)
                .' | '.$this->translator->get('core::cookies.table.provider', [], $locale)
                .' | '.$this->translator->get('core::cookies.table.lifetime', [], $locale).' |',
            '|---|---|---|---|---|',
        ];

        foreach ($this->cookies->all() as $cookie) {
            $rows[] = '| `'.$cookie->name.'`'
                .' | '.$this->categoryLabel($cookie->category, $locale)
                .' | '.$this->cell($this->translator->get($cookie->purposeKey, [], $locale))
                .' | '.$this->cell($cookie->provider ?? $this->translator->get('core::cookies.providers.first_party', [], $locale))
                .' | '.$this->cell($this->translator->get($cookie->lifetimeKey, [], $locale)).' |';
        }

        return implode('
', $rows);
    }

    private function categoryLabel(ConsentCategory $category, string $locale): string
    {
        return $this->translator->get(match ($category) {
            ConsentCategory::Necessary => 'core::cookies.categories.necessary',
            ConsentCategory::Analytics => 'core::cookies.categories.analytics',
            ConsentCategory::Marketing => 'core::cookies.categories.marketing',
        }, [], $locale);
    }

    private function cell(mixed $text): string
    {
        return str_replace(['|', '
'], ['/', ' '], is_string($text) ? $text : '');
    }

    /**
     * @return array{0: string, 1: list<array{id: string, title: string}>}
     */
    private function withSectionAnchors(string $html): array
    {
        /** @var list<array{id: string, title: string}> $sections */
        $sections = [];
        /** @var array<string, int> $used */
        $used = [];

        $result = preg_replace_callback(
            '/<h2>(.*?)<\/h2>/s',
            /** @param array<int|string, string> $match */
            function (array $match) use (&$sections, &$used): string {
                $title = trim(strip_tags($match[1]));
                $id = Str::slug($title);
                $id = $id === '' ? 'section' : $id;

                if (isset($used[$id])) {
                    $used[$id]++;
                    $id .= '-'.$used[$id];
                } else {
                    $used[$id] = 1;
                }

                $sections[] = ['id' => $id, 'title' => $title];

                return '<h2 id="'.e($id).'">'.$match[1].'</h2>';
            },
            $html,
        );

        return [$result ?? $html, $sections];
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function title(array $definition, string $locale): string
    {
        $titles = $definition['titles'] ?? [];
        $titles = is_array($titles) ? $titles : [];

        $title = $titles[$locale] ?? $titles[$this->defaultLocale()] ?? null;

        return is_string($title) ? $title : '';
    }

    private function defaultLocale(): string
    {
        return $this->string('legal.default_locale') ?: 'hu';
    }

    private function string(string $key): string
    {
        $value = $this->config->get($key);

        return is_string($value) ? $value : '';
    }
}
