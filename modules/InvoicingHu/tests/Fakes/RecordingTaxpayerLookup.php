<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Fakes;

use FountainTrade\Core\Contracts\Tenancy\TaxpayerLookup;
use FountainTrade\Core\Contracts\Tenancy\TaxpayerLookupResult;

final class RecordingTaxpayerLookup implements TaxpayerLookup
{
    /**
     * @var list<string>
     */
    public array $lookedUp = [];

    public function __construct(private readonly TaxpayerLookupResult $result) {}

    public function lookup(string $taxNumber): TaxpayerLookupResult
    {
        $this->lookedUp[] = $taxNumber;

        return $this->result;
    }
}
