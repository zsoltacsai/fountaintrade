<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use FountainTrade\Core\Contracts\Legal\LegalDocuments;
use Inertia\Inertia;
use Inertia\Response;

final readonly class LegalDocumentController
{
    public function __construct(private LegalDocuments $documents) {}

    public function terms(): Response
    {
        return $this->render('terms');
    }

    public function privacy(): Response
    {
        return $this->render('privacy');
    }

    public function dpa(): Response
    {
        return $this->render('dpa');
    }

    private function render(string $key): Response
    {
        $legal = $this->documents->find($key, app()->getLocale());

        if ($legal === null) {
            abort(404);
        }

        return Inertia::render('legal/Document', [
            'document' => [
                'key' => $legal->key,
                'title' => $legal->title,
                'html' => $legal->html,
                'version' => $legal->version,
                'updatedAt' => $legal->updatedAt,
                'reviewed' => $legal->reviewed,
                'translated' => $legal->translated,
                'authoritative' => app()->getLocale() === config('legal.default_locale'),
            ],
            'sections' => $legal->sections,
        ]);
    }
}
