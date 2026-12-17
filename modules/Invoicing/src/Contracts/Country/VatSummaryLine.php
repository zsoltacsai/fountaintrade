<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

use FountainTrade\Invoicing\Contracts\InvoiceLineData;

final readonly class VatSummaryLine
{
    public function __construct(
        public int $vatRateBasisPoints,
        public ?string $vatRateCode,
        public int $netTotal,
        public int $vatTotal,
        public int $grossTotal,
    ) {}

    /**
     * @param  list<InvoiceLineData>  $lines
     * @return list<self>
     */
    public static function group(array $lines): array
    {
        $summary = [];

        foreach ($lines as $line) {
            $key = $line->vatRateBasisPoints.'|'.($line->vatRateCode ?? '');
            $current = $summary[$key] ?? new self($line->vatRateBasisPoints, $line->vatRateCode, 0, 0, 0);
            $summary[$key] = new self(
                $current->vatRateBasisPoints,
                $current->vatRateCode,
                $current->netTotal + $line->netTotal,
                $current->vatTotal + $line->vatTotal,
                $current->grossTotal + $line->grossTotal,
            );
        }

        return array_values($summary);
    }
}
