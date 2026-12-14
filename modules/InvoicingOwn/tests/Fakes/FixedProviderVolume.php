<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests\Fakes;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\InvoiceProviderVolume;

final class FixedProviderVolume implements InvoiceProviderVolume
{
    /** @var list<string> */
    public array $events = [];

    public ?CarbonImmutable $from = null;

    public function __construct(public int $count, private readonly ?\Closure $onCount = null) {}

    public function issuedCount(string $providerCode, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $this->from = $from;
        $this->events[] = 'count';

        if ($this->onCount !== null) {
            ($this->onCount)();
        }

        return $this->count;
    }
}
