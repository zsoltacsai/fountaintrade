<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class LocalizedRoutesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function locales(): array
    {
        return [
            'hungarian' => ['hu'],
            'english' => ['en'],
        ];
    }

    #[DataProvider('locales')]
    public function test_the_landing_page_is_available_under_the_locale_prefix(string $locale): void
    {
        $this->get('/'.$locale)
            ->assertOk()
            ->assertSee('<html lang="'.$locale.'"', false)
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('Welcome')
                ->where('i18n.locale', $locale),
            );
    }

    #[DataProvider('locales')]
    public function test_the_legal_pages_are_available_under_the_locale_prefix(string $locale): void
    {
        $this->get('/'.$locale.'/terms')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('legal/Document')
                ->where('document.key', 'terms'),
            );
    }

    public function test_the_hungarian_legal_page_renders_in_hungarian(): void
    {
        $this->get('/hu/privacy')
            ->assertOk()
            ->assertSee('<html lang="hu"', false);
    }

    public function test_an_unsupported_locale_is_missing(): void
    {
        $this->get('/de')->assertNotFound();
        $this->get('/de/terms')->assertNotFound();
    }

    public function test_the_prefixed_urls_are_registered(): void
    {
        $this->assertSame(url('/hu'), route('localized.home', ['locale' => 'hu']));
        $this->assertSame(url('/en/terms'), route('localized.terms', ['locale' => 'en']));
    }
}
