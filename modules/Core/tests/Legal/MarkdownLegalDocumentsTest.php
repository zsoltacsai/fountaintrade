<?php

declare(strict_types=1);

namespace FountainTrade\Core\Tests\Legal;

use FountainTrade\Core\Contracts\Legal\LegalDocuments;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $document = $this->app->make(LegalDocuments::class)->find('privacy', 'hu');

        $this->assertNotNull($document);
        $this->assertStringContainsString('vendolum_visitor', $document->html);
        $this->assertStringContainsString('vendolum-session', $document->html);
    }

    public function test_the_privacy_notice_has_an_english_text(): void
    {
        $document = $this->app->make(LegalDocuments::class)->find('privacy', 'en');

        $this->assertNotNull($document);
        $this->assertTrue($document->translated);
        $this->assertSame('Privacy Notice', $document->title);
        $this->assertStringContainsString('Your rights', $document->html);
        $this->assertStringNotContainsString('{{', $document->html);
        $this->assertStringContainsString('vendolum_visitor', $document->html);
        $this->assertNotEmpty($document->sections);
    }

    public function test_another_locale_falls_back_to_the_hungarian_text(): void
    {
        $document = $this->app->make(LegalDocuments::class)->find('terms', 'en');

        $this->assertNotNull($document);
        $this->assertFalse($document->translated);
        $this->assertSame('Terms of Service', $document->title);
        $this->assertStringContainsString('<h2 id="', $document->html);
    }

    public function test_an_unknown_document_is_missing(): void
    {
        $documents = $this->app->make(LegalDocuments::class);

        $this->assertNull($documents->find('missing', 'hu'));
        $this->assertSame(['terms', 'privacy', 'cookies', 'dpa', 'customer_privacy_notice', 'processing_record', 'request_responses'], $documents->keys());
    }
}
