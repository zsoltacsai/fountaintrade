<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Documents;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\Country\NumberingRules;

final readonly class OwnDocumentInput
{
    /**
     * @param  array<string, mixed>  $body
     */
    public function __construct(
        public int $invoiceId,
        public string $operationKey,
        public CarbonImmutable $issueDate,
        public CarbonImmutable $issuedAt,
        public ?CarbonImmutable $fulfillmentDate,
        public ?CarbonImmutable $dueDate,
        public string $currencyCode,
        public int $netTotal,
        public int $taxTotal,
        public int $grossTotal,
        public string $profileCountryCode,
        public string $profileVersion,
        public NumberingRules $numbering,
        public string $templateVersion,
        public string $renderer,
        public string $rendererVersion,
        public string $appearance,
        public array $body,
        public ?OwnCorrectionRequest $correction = null,
    ) {}
}
