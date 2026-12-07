<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Privacy;

use FountainTrade\Core\Contracts\Legal\LegalDocuments;
use FountainTrade\Core\Contracts\Privacy\ConsentCategory;
use FountainTrade\Core\Contracts\Privacy\CookieRegistry;
use Tests\TestCase;

final class CookieRegistryTest extends TestCase
{
    public function test_the_registry_resolves_the_configured_cookie_names(): void
    {
        $names = array_map(
            static fn ($cookie): string => $cookie->name,
            $this->app->make(CookieRegistry::class)->all(),
        );

        $this->assertContains((string) config('session.cookie'), $names);
        $this->assertContains('XSRF-TOKEN', $names);
        $this->assertContains((string) config('core_privacy.visitor_cookie'), $names);
        $this->assertContains((string) config('core_privacy.consent_cookie'), $names);
        $this->assertContains('appearance', $names);
        $this->assertContains('sidebar_state', $names);
    }

    public function test_every_registered_cookie_is_currently_necessary_and_has_texts(): void
    {
        $registry = $this->app->make(CookieRegistry::class);

        $this->assertCount(count($registry->all()), $registry->forCategory(ConsentCategory::Necessary));
        $this->assertSame([], $registry->forCategory(ConsentCategory::Analytics));
        $this->assertSame([], $registry->forCategory(ConsentCategory::Marketing));

        foreach ($registry->all() as $cookie) {
            $this->assertNotSame($cookie->purposeKey, __($cookie->purposeKey), $cookie->name);
            $this->assertNotSame($cookie->lifetimeKey, __($cookie->lifetimeKey), $cookie->name);
        }
    }

    public function test_every_registered_cookie_is_first_party_unless_a_provider_is_named(): void
    {
        foreach ($this->app->make(CookieRegistry::class)->all() as $cookie) {
            $this->assertNull($cookie->provider, $cookie->name);
        }

        config(['core_privacy.cookies' => [
            ['name' => 'own', 'category' => 'necessary', 'purpose' => 'session', 'lifetime' => 'year', 'provider' => 'first_party'],
            ['name' => 'implicit', 'category' => 'necessary', 'purpose' => 'session', 'lifetime' => 'year'],
            ['name' => '_ga', 'category' => 'analytics', 'purpose' => 'session', 'lifetime' => 'year', 'provider' => 'Example Analytics Ltd'],
        ]]);

        $providers = array_map(
            static fn ($cookie): ?string => $cookie->provider,
            $this->app->make(CookieRegistry::class)->all(),
        );

        $this->assertSame([null, null, 'Example Analytics Ltd'], $providers);
    }

    public function test_the_generated_table_names_the_provider_of_each_cookie(): void
    {
        config(['core_privacy.cookies' => [
            ['name' => 'own', 'category' => 'necessary', 'purpose' => 'session', 'lifetime' => 'year', 'provider' => 'first_party'],
            ['name' => '_ga', 'category' => 'analytics', 'purpose' => 'session', 'lifetime' => 'year', 'provider' => 'Example Analytics Ltd'],
        ]]);

        $document = $this->app->make(LegalDocuments::class)->find('privacy', 'hu');

        $this->assertNotNull($document);
        $this->assertStringContainsString('Szolgáltató', $document->html);
        $this->assertStringContainsString('Vendolum (első fél)', $document->html);
        $this->assertStringContainsString('Example Analytics Ltd', $document->html);
    }

    public function test_a_cookie_with_an_unknown_category_or_name_is_skipped(): void
    {
        config(['core_privacy.cookies' => [
            ['name' => 'ok', 'category' => 'necessary', 'purpose' => 'session', 'lifetime' => 'year'],
            ['name' => 'bad-category', 'category' => 'tracking', 'purpose' => 'x', 'lifetime' => 'y'],
            ['name_config' => 'missing.config', 'category' => 'necessary', 'purpose' => 'session', 'lifetime' => 'year'],
            ['name' => 'bad-purpose', 'category' => 'necessary', 'purpose' => 'unknown', 'lifetime' => 'year'],
        ]]);

        $names = array_map(
            static fn ($cookie): string => $cookie->name,
            $this->app->make(CookieRegistry::class)->all(),
        );

        $this->assertSame(['ok'], $names);
    }

    public function test_the_privacy_notice_lists_every_registered_cookie_in_both_locales_of_the_text(): void
    {
        $document = $this->app->make(LegalDocuments::class)->find('privacy', 'hu');

        $this->assertNotNull($document);
        $this->assertStringNotContainsString('{{', $document->html);
        $this->assertStringContainsString('<table>', $document->html);
        $this->assertStringContainsString('Feltétlenül szükséges', $document->html);

        foreach ($this->app->make(CookieRegistry::class)->all() as $cookie) {
            $this->assertStringContainsString($cookie->name, $document->html);
        }
    }

    public function test_a_translated_text_gets_a_table_in_its_own_language(): void
    {
        $this->app->make('files')->ensureDirectoryExists(resource_path('legal/en'));
        $path = resource_path('legal/en/adatkezelesi-tajekoztato.md');
        file_put_contents($path, "# Privacy notice\n\n## 5. Cookies\n\n{{cookies.table}}\n");

        try {
            $document = $this->app->make(LegalDocuments::class)->find('privacy', 'en');
        } finally {
            unlink($path);
            @rmdir(dirname($path));
        }

        $this->assertNotNull($document);
        $this->assertStringContainsString('Strictly necessary', $document->html);
        $this->assertStringContainsString('Purpose', $document->html);
    }
}
