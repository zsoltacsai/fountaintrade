<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $provider
 * @property string $provider_event_id
 * @property string $event_type
 * @property bool $livemode
 * @property string|null $subscription_ref
 * @property string $status
 * @property int $attempts
 * @property string|null $error_code
 * @property string|null $payload
 * @property Carbon|null $occurred_at
 * @property Carbon $received_at
 * @property Carbon|null $processed_at
 */
#[Fillable([
    'provider',
    'provider_event_id',
    'event_type',
    'livemode',
    'subscription_ref',
    'status',
    'attempts',
    'error_code',
    'payload',
    'occurred_at',
    'received_at',
    'processed_at',
])]
final class WebhookEvent extends Model
{
    public const string RECEIVED = 'received';

    public const string PROCESSED = 'processed';

    public const string IGNORED = 'ignored';

    public const string FAILED = 'failed';

    protected $table = 'billing_webhook_events';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'livemode' => 'boolean',
            'attempts' => 'integer',
            'occurred_at' => 'datetime',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
