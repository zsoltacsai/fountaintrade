<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;

final readonly class LinkWriter
{
    public function __construct(private TenantContext $tenantContext) {}

    public function insert(int $connectionId, int $productId, ?string $externalId, ?string $externalParentId, ?string $externalSku, LinkStatus $status, string $matchedBy, ?int $actorId): bool
    {
        return ProductLink::query()->insertOrIgnore([
            'tenant_id' => (int) $this->tenantContext->currentTenantId(),
            'connection_id' => $connectionId,
            'product_id' => $productId,
            'external_id' => $externalId,
            'external_parent_id' => $externalParentId,
            'external_sku' => $externalSku === null ? null : mb_substr($externalSku, 0, 190),
            'status' => $status->value,
            'matched_by' => $matchedBy,
            'created_by' => $actorId,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }
}
