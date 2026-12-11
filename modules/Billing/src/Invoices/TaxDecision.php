<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Invoices;

final readonly class TaxDecision
{
    public function __construct(
        public TaxTreatment $treatment,
        public int $rateBasisPoints,
        public string $customerCountry,
        public ?string $customerVatId,
        public ?string $viesRef,
        public ?string $reviewReason = null,
    ) {}

    public function withReview(string $reason): self
    {
        return new self($this->treatment, $this->rateBasisPoints, $this->customerCountry, $this->customerVatId, $this->viesRef, $this->reviewReason ?? $reason);
    }

    /**
     * @return array{net: int, tax: int}
     */
    public function split(int $grossMinor): array
    {
        if ($this->rateBasisPoints === 0) {
            return ['net' => $grossMinor, 'tax' => 0];
        }

        $net = intdiv($grossMinor * 10000 + intdiv(10000 + $this->rateBasisPoints, 2), 10000 + $this->rateBasisPoints);

        return ['net' => $net, 'tax' => $grossMinor - $net];
    }
}
