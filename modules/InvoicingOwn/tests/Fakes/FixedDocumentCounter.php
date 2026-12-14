<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests\Fakes;

use Carbon\CarbonImmutable;
use Closure;
use FountainTrade\InvoicingOwn\Quota\IssuedDocumentCounter;

final class FixedDocumentCounter implements IssuedDocumentCounter
{
    public ?CarbonImmutable $from = null;

    public function __construct(public int $count, private readonly ?Closure $onCount = null) {}

    public function count(CarbonImmutable $from, CarbonImmutable $to): int
    {
        $this->from = $from;

        if ($this->onCount !== null) {
            ($this->onCount)();
        }

        return $this->count;
    }
}
