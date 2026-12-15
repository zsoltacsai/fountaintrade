<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Pdf;

enum PdfCompletion: string
{
    case Stored = 'stored';
    case AlreadyStored = 'already_stored';
    case RendererMismatch = 'renderer_mismatch';
    case PayloadMismatch = 'payload_mismatch';
    case Failed = 'failed';

    public function hasPdf(): bool
    {
        return $this === self::Stored || $this === self::AlreadyStored;
    }
}
