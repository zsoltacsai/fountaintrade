<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Services;

final readonly class VatAmounts
{
    public function __construct(
        public int $net,
        public int $vat,
        public int $gross,
    ) {}

    public static function zero(): self
    {
        return new self(0, 0, 0);
    }

    public function plus(self $other): self
    {
        return new self($this->net + $other->net, $this->vat + $other->vat, $this->gross + $other->gross);
    }

    public function negated(): self
    {
        return new self(-$this->net, -$this->vat, -$this->gross);
    }

    public function isBalanced(): bool
    {
        return $this->net + $this->vat === $this->gross;
    }

    public function equals(self $other): bool
    {
        return $this->net === $other->net && $this->vat === $other->vat && $this->gross === $other->gross;
    }
}
