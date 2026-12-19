<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Money\Money;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $product_id
 * @property int $price_minor
 * @property string $currency_code
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 */
final class FeedPromotion extends Model
{
    use BelongsToTenant;

    protected $table = 'channels_feed_promotions';

    protected $guarded = [];

    public function price(): Money
    {
        return Money::ofMinor($this->price_minor, $this->currency_code);
    }

    public function isActiveAt(CarbonImmutable $moment): bool
    {
        return ($this->starts_at === null || $this->starts_at <= $moment) && ($this->ends_at === null || $this->ends_at >= $moment);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }
}
