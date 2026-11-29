<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use FountainTrade\Core\Contracts\Legal\LegalDocuments;
use Inertia\Inertia;
use Inertia\Response;

final class LegalDocumentController
{
    public function show(string $document, LegalDocuments $documents): Response
    {
        $legal = $documents->find($document, app()->getLocale());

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
