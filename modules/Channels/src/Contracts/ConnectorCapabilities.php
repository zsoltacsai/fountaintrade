<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

final readonly class ConnectorCapabilities
{
    /**
     * @param  list<FieldGroup>  $fieldGroups
     * @param  list<string>  $credentialFields
     */
    public function __construct(
        public int $batchSize,
        public array $fieldGroups,
        public bool $supportsWebhooks,
        public PriceBasis $priceBasis,
        public bool $integerStock,
        public bool $signatureHasTimestamp = false,
        public bool $signatureHasNonce = false,
        public bool $providesRevision = false,
        public bool $storesMetadata = false,
        public bool $searchesMetadata = false,
        public array $credentialFields = [],
    ) {}

    public function supports(FieldGroup $group): bool
    {
        return in_array($group, $this->fieldGroups, true);
    }
}
