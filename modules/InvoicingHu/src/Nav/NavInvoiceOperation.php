<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Nav;

final readonly class NavInvoiceOperation
{
    public const string CREATE = 'CREATE';

    public const string MODIFY = 'MODIFY';

    public const string STORNO = 'STORNO';

    public function __construct(
        public string $operation,
        public string $xml,
        public ?string $electronicInvoiceHash = null,
    ) {}

    public function encoded(): string
    {
        return base64_encode($this->xml);
    }
}
