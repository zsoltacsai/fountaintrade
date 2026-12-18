<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Providers;

use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;

final readonly class OwnManagementGate
{
    public function __construct(
        private OwnInvoicerActivation $activation,
        private OwnIssuanceGate $gate,
    ) {}

    public function blocker(int $actorId): ?string
    {
        if (! $this->activation->flagActive()) {
            return 'feature_disabled';
        }

        if (! $this->gate->packageEntitled()) {
            return 'package_not_entitled';
        }

        if (! $this->gate->actorMayManage($actorId)) {
            return 'not_authorized';
        }

        return null;
    }
}
