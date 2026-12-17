<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $recipient_hash
 * @property string $reason
 * @property int|null $delivery_id
 * @property CarbonImmutable $created_at
 */
final class DeliveryBlock extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $table = 'invoicing_delivery_blocks';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
