<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Http\Controllers;

use FountainTrade\InvoicingOwn\Documentation\UserGuide;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final readonly class OwnGuideController
{
    public function __construct(private UserGuide $guide) {}

    public function download(): Response
    {
        Gate::authorize('invoicing.invoices.view');

        return response($this->guide->contents(), 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$this->guide->fileName().'"',
            'X-Content-Type-Options' => 'nosniff',
            'X-Guide-Version' => $this->guide->version(),
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
