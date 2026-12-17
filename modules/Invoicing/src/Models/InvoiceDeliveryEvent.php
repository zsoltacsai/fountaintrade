<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $delivery_id
 * @property string $type
 * @property string $event_key
 * @property string|null $provider_event_id
 * @property string|null $detail
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $created_at
 */
final class InvoiceDeliveryEvent extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $table = 'invoicingmail_events';

    protected $guarded = [];

    public static function record(
        int $deliveryId,
        string $type,
        CarbonImmutable $occurredAt,
        ?string $detail = null,
        ?string $providerEventId = null,
        string $discriminator = '',
    ): bool {
        $providerEventId = $providerEventId === '' ? null : $providerEventId;

        try {
            self::query()->create([
                'delivery_id' => $deliveryId,
                'type' => $type,
                'event_key' => self::keyFor($deliveryId, $type, $occurredAt, $providerEventId, $discriminator),
                'provider_event_id' => $providerEventId === null ? null : mb_substr($providerEventId, 0, 128),
                'detail' => $detail === null ? null : mb_substr($detail, 0, 255),
                'occurred_at' => $occurredAt,
                'created_at' => $occurredAt,
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public static function keyFor(int $deliveryId, string $type, CarbonImmutable $occurredAt, ?string $providerEventId, string $discriminator = ''): string
    {
        if ($providerEventId !== null && $providerEventId !== '') {
            return hash('sha256', 'provider|'.$providerEventId);
        }

        return hash('sha256', implode('|', ['local', $deliveryId, $type, $occurredAt->getTimestamp(), $discriminator]));
    }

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
