<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Contracts\LinkStatus;
use FountainTrade\Channels\Models\ProductLink;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;

final readonly class LinkWriter
{
    public function __construct(private TenantContext $tenantContext) {}

    public const int MAX_SKU_LENGTH = 190;

    public function insert(int $connectionId, int $productId, ?string $externalId, ?string $externalParentId, ?string $externalSku, LinkStatus $status, string $matchedBy, ?int $actorId): bool
    {
        if ($externalSku !== null && mb_strlen($externalSku) > self::MAX_SKU_LENGTH) {
            throw InvalidChannelOperation::because('sku_too_long');
        }

        return ProductLink::query()->insertOrIgnore([
            'tenant_id' => (int) $this->tenantContext->currentTenantId(),
            'connection_id' => $connectionId,
            'product_id' => $productId,
            'external_id' => $externalId,
            'external_parent_id' => $externalParentId,
            'external_sku' => $externalSku,
            'status' => $status->value,
            'matched_by' => $matchedBy,
            'created_by' => $actorId,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }
}
