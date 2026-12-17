<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $connection_id
 * @property string $external_id
 * @property string $number
 * @property string $external_status
 * @property string $status
 * @property list<string>|null $attention
 * @property string $currency_code
 * @property int $net_total
 * @property int $tax_total
 * @property int $gross_total
 * @property int $shipping_gross
 * @property int $discount_gross
 * @property bool $prices_include_tax
 * @property CarbonImmutable $placed_at
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable $external_modified_at
 * @property string|null $external_revision
 * @property string $content_hash
 * @property CarbonImmutable $last_fetched_at
 * @property int $version
 * @property array<string, string>|null $buyer
 * @property string|null $buyer_note
 * @property string|null $payment_method_title
 * @property bool $changed_after_approval
 * @property string $source
 * @property CarbonImmutable $first_received_at
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property int|null $rejected_by
 * @property CarbonImmutable|null $rejected_at
 * @property string|null $reject_reason
 * @property string|null $operation_key
 * @property int|null $fulfilment_site_id
 * @property string|null $buyer_email_hash
 * @property int|null $customer_id
 * @property int|null $invoice_id
 */
final class Order extends Model
{
    use BelongsToTenant;

    public const string RECEIVED = 'received';

    public const string NEEDS_ATTENTION = 'needs_attention';

    public const string APPROVED = 'approved';

    public const string REJECTED = 'rejected';

    public const string CANCELLED = 'cancelled';

    protected $table = 'channels_orders';

    protected $guarded = [];

    /**
     * @var list<string>
     */
    protected $hidden = ['buyer', 'buyer_note'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attention' => 'array',
            'prices_include_tax' => 'boolean',
            'changed_after_approval' => 'boolean',
            'buyer' => 'encrypted:array',
            'buyer_note' => 'encrypted',
            'placed_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'external_modified_at' => 'immutable_datetime',
            'last_fetched_at' => 'immutable_datetime',
            'first_received_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'rejected_at' => 'immutable_datetime',
            'version' => 'integer',
        ];
    }

    /**
     * @return HasMany<OrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class, 'order_id')->orderBy('id');
    }
}
