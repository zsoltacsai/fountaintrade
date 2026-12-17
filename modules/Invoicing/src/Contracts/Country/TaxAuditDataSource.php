<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

interface TaxAuditDataSource
{
    /**
     * @throws TaxAuditDocumentUnbuildable
     */
    public function auditXml(IssuedDocumentData $document, bool $includePrivateBuyerData): string;
}
