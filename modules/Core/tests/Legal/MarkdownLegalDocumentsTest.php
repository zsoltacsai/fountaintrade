<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Legal;

use FountainTrade\Core\Contracts\Legal\LegalDocuments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class MarkdownLegalDocumentsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function documents(): array
    {
        return [
            'terms' => ['terms', 'Általános Szerződési Feltételek'],
            'privacy' => ['privacy', 'Adatkezelési tájékoztató'],
            'dpa' => ['dpa', 'Adatfeldolgozói szerződés'],
        ];
    }

    #[DataProvider('documents')]
    public function test_it_renders_the_hungarian_documents_without_placeholders(string $key, string $title): void
    {
        $document = $this->app->make(LegalDocuments::class)->find($key, 'hu');

        $this->assertNotNull($document);
        $this->assertSame($title, $document->title);
        $this->assertTrue($document->translated);
        $this->assertFalse($document->reviewed);
        $this->assertStringNotContainsString('{{', $document->html);
        $this->assertStringContainsString('<h2 id="', $document->html);
        $this->assertNotEmpty($document->sections);
    }

    public function test_the_privacy_notice_uses_the_configured_cookie_names(): void
    {
        $documents = $this->app->make(LegalDocuments::class);
        $sessionCookie = Str::slug((string) config('app.name')).'-session';
        $visitorCookie = (string) config('core_privacy.visitor_cookie');

        foreach (['hu', 'en'] as $locale) {
            $document = $documents->find('privacy', $locale);

            $this->assertNotNull($document);
            $this->assertStringContainsString($visitorCookie, $document->html);
            $this->assertStringContainsString($sessionCookie, $document->html);
        }
    }

    public function test_it_renders_the_english_documents_with_english_variables(): void
    {
        $document = $this->app->make(LegalDocuments::class)->find('terms', 'en');

        $this->assertNotNull($document);
        $this->assertTrue($document->translated);
        $this->assertSame('Terms of Service', $document->title);
        $this->assertStringNotContainsString('{{', $document->html);
        $this->assertStringContainsString('monthly', $document->html);
        $this->assertStringContainsString('99.5%', $document->html);
        $this->assertStringContainsString('[Registered office]', $document->html);
        $this->assertStringContainsString('<h2 id="', $document->html);
        $this->assertNotEmpty($document->sections);
    }

    public function test_an_unsupported_locale_falls_back_to_the_hungarian_text(): void
    {
        $document = $this->app->make(LegalDocuments::class)->find('terms', 'de');

        $this->assertNotNull($document);
        $this->assertFalse($document->translated);
        $this->assertSame('Általános Szerződési Feltételek', $document->title);
        $this->assertStringContainsString('<h2 id="', $document->html);
    }

    public function test_an_unknown_document_is_missing(): void
    {
        $documents = $this->app->make(LegalDocuments::class);

        $this->assertNull($documents->find('missing', 'hu'));
        $this->assertSame(['terms', 'privacy', 'dpa'], $documents->keys());
    }
}
