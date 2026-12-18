<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $item_type
 * @property string $item_slug
 * @property string $currency
 * @property string $cycle
 * @property int $price_version
 * @property int $amount_minor
 * @property Carbon|null $valid_from
 * @property Carbon|null $valid_until
 * @property string $status
 */
#[Fillable([
    'item_type',
    'item_slug',
    'currency',
    'cycle',
    'price_version',
    'amount_minor',
    'valid_from',
    'valid_until',
    'status',
])]
final class Price extends Model
{
    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_ACTIVE = 'active';

    public const string STATUS_RETIRED = 'retired';

    public const string STATUS_DISCARDED = 'discarded';

    public const string TYPE_PLAN = 'plan';

    public const string TYPE_ADDON = 'addon';

    protected $table = 'billing_prices';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_version' => 'integer',
            'amount_minor' => 'integer',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
        ];
    }
}
