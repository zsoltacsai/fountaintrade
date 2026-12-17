<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Invoicing\Delivery\DeliveryStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $invoice_id
 * @property int|null $attempt_of_delivery_id
 * @property int|null $actor_id
 * @property string $channel
 * @property DeliveryStatus $status
 * @property string|null $tracking
 * @property string|null $recipient
 * @property string|null $recipient_hash
 * @property string|null $message
 * @property string $subject
 * @property string $locale
 * @property string|null $provider_message_id
 * @property string|null $failure_code
 * @property string|null $attempt_token
 * @property CarbonImmutable $queued_at
 * @property CarbonImmutable|null $claimed_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $failed_at
 * @property CarbonImmutable|null $recipient_cleared_at
 */
final class InvoiceDelivery extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $table = 'invoicingmail_deliveries';

    protected $guarded = [];

    protected $hidden = ['recipient', 'recipient_hash', 'message'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DeliveryStatus::class,
            'recipient' => 'encrypted',
            'message' => 'encrypted',
            'queued_at' => 'immutable_datetime',
            'claimed_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
            'recipient_cleared_at' => 'immutable_datetime',
        ];
    }
}
