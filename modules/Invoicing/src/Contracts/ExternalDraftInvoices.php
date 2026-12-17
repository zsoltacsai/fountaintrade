<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

interface ExternalDraftInvoices
{
    /**
     * @throws ExternalDraftRejected
     */
    public function create(ExternalInvoiceDraft $draft): ExternalDraftResult;

    /**
     * @throws ExternalDraftRejected
     */
    public function find(string $source, string $reference): ?ExternalDraftResult;
}
