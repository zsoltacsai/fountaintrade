<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

final readonly class TaxReportOutcome
{
    /**
     * @param  list<string>  $messageCodes
     */
    public function __construct(
        public TaxReportOutcomeKind $kind,
        public ?string $code = null,
        public array $messageCodes = [],
    ) {}
}
