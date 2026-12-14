<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Quota;

use Carbon\CarbonImmutable;
use FountainTrade\InvoicingOwn\Models\OwnDocument;

final class EloquentIssuedDocumentCounter implements IssuedDocumentCounter
{
    public function count(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return OwnDocument::query()
            ->where('type', 'normal')
            ->where('issued_at', '>=', $from)
            ->where('issued_at', '<', $to)
            ->count();
    }
}
