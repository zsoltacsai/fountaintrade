<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Reporting;

use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Documents\OwnIssueRefused;
use FountainTrade\InvoicingOwn\Providers\OwnIssuanceGate;

final readonly class ReportingGate
{
    public function __construct(
        private OwnInvoicerActivation $activation,
        private OwnIssuanceGate $gate,
    ) {}

    /**
     * @throws OwnIssueRefused
     */
    public function assertMayQueue(?int $actorId, string $countryCode): void
    {
        if (! $this->activation->flagActive()) {
            throw OwnIssueRefused::because('own_issuance_not_ready');
        }

        if (! $this->gate->packageEntitled($countryCode)) {
            throw OwnIssueRefused::because('package_not_entitled');
        }

        if (! $this->gate->actorMayIssue($actorId)) {
            throw OwnIssueRefused::because('not_authorized');
        }
    }
}
