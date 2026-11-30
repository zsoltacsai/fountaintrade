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
        $currency = $locale === 'hu' ? 'HUF' : 'EUR';

        $this->get('/'.$locale)
            ->assertOk()
            ->assertSee('<html lang="'.$locale.'"', false)
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('Welcome')
                ->where('i18n.locale', $locale)
                ->where('i18n.currency', $currency)
                ->where('publicPage', 'home'),
            );
    }

    #[DataProvider('locales')]
    public function test_the_legal_pages_are_available_under_the_locale_prefix(string $locale): void
    {
        $this->get('/'.$locale.'/terms')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('legal/Document')
                ->where('document.key', 'terms')
                ->where('document.translated', true)
                ->where('document.authoritative', $locale === 'hu')
                ->where('publicPage', 'terms'),
            );
    }

    public function test_switching_the_locale_on_a_localized_page_keeps_the_page(): void
    {
        $this->from('/en')
            ->post(route('locale.update'), ['locale' => 'hu'])
            ->assertRedirect('/hu');

        $this->from('/en/terms')
            ->post(route('locale.update'), ['locale' => 'hu'])
            ->assertRedirect('/hu/terms');

        $this->from('/hu/privacy?tab=1')
            ->post(route('locale.update'), ['locale' => 'en'])
            ->assertRedirect('/en/privacy?tab=1');
    }

    public function test_switching_the_locale_on_an_unprefixed_page_keeps_the_path(): void
    {
        $this->from('/terms')
            ->post(route('locale.update'), ['locale' => 'en'])
            ->assertRedirect(url('/terms'));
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
