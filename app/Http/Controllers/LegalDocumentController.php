<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use FountainTrade\Core\Contracts\Legal\DataProcessingAgreement;
use FountainTrade\Core\Contracts\Legal\LegalDocument;
use FountainTrade\Core\Contracts\Legal\LegalDocuments;
use Inertia\Inertia;
use Inertia\Response;

final readonly class LegalDocumentController
{
    public function __construct(
        private LegalDocuments $documents,
        private DataProcessingAgreement $agreement,
    ) {}

    public function terms(): Response
    {
        return $this->render('terms');
    }

    public function privacy(): Response
    {
        return $this->render('privacy');
    }

    public function cookies(): Response
    {
        return $this->render('cookies');
    }

    public function dpa(): Response
    {
        return $this->present($this->agreement->forPublic(app()->getLocale()));
    }

    private function render(string $key): Response
    {
        return $this->present($this->documents->find($key, app()->getLocale()));
    }

    private function present(?LegalDocument $legal): Response
    {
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
            ],
            'sections' => $legal->sections,
        ]);
    }
}
