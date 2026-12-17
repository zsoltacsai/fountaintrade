<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $delivery_id
 * @property string $type
 * @property string|null $provider_event_id
 * @property string|null $detail
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $created_at
 */
final class InvoiceDeliveryEvent extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $table = 'invoicing_delivery_events';

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
