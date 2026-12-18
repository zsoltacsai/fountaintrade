<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Monitoring\InvoicingOperations;
use Inertia\Inertia;
use Inertia\Response;

final readonly class InvoicingController
{
    public function __invoke(InvoicingOperations $operations): Response
    {
        return Inertia::render('admin/Invoicing', $operations->overview());
    }
}
