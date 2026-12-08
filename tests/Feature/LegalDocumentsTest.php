<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class LegalDocumentsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function documents(): array
    {
        return [
            'terms' => ['/terms', 'terms'],
            'privacy' => ['/privacy', 'privacy'],
            'cookies' => ['/cookies', 'cookies'],
            'dpa' => ['/dpa', 'dpa'],
        ];
    }

    #[DataProvider('documents')]
    public function test_each_legal_document_is_public(string $path, string $key): void
    {
        $titles = config('legal.documents.'.$key.'.titles');
        $title = is_array($titles) ? ($titles[app()->getLocale()] ?? $titles['hu'] ?? null) : null;

        $this->get($path)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('legal/Document')
                ->where('document.title', $title)
                ->where('document.reviewed', false)
                ->has('document.html')
                ->has('sections'),
            );
    }

    public function test_the_document_routes_are_registered(): void
    {
        $this->assertSame(url('/terms'), route('terms'));
        $this->assertSame(url('/privacy'), route('privacy'));
        $this->assertSame(url('/cookies'), route('cookies'));
        $this->assertSame(url('/dpa'), route('dpa'));
    }
}
