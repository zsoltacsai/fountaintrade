<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $location_id
 * @property int $device_number
 * @property string $name
 * @property string|null $pairing_code_hash
 * @property Carbon|null $pairing_expires_at
 * @property string|null $token_hash
 * @property int|null $paired_by
 * @property Carbon|null $paired_at
 * @property Carbon|null $revoked_at
 * @property Carbon|null $last_contact_at
 * @property Carbon|null $session_started_at
 * @property Carbon|null $session_anchor_at
 * @property int $last_receipt_serial
 * @property int $last_device_sequence
 * @property int|null $created_by
 */
#[Fillable([
    'location_id',
    'device_number',
    'name',
    'pairing_code_hash',
    'pairing_expires_at',
    'token_hash',
    'paired_by',
    'paired_at',
    'revoked_at',
    'last_contact_at',
    'session_started_at',
    'session_anchor_at',
    'last_receipt_serial',
    'last_device_sequence',
    'created_by',
])]
#[Hidden(['pairing_code_hash', 'token_hash'])]
final class Device extends Model
{
    use BelongsToTenant;

    protected $table = 'pos_devices';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'device_number' => 'integer',
            'pairing_expires_at' => 'immutable_datetime',
            'paired_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'last_contact_at' => 'immutable_datetime',
            'session_started_at' => 'immutable_datetime',
            'session_anchor_at' => 'immutable_datetime',
            'last_receipt_serial' => 'integer',
            'last_device_sequence' => 'integer',
        ];
    }

    public function receiptPrefix(): string
    {
        return sprintf('FT-D%02d-', $this->device_number);
    }

    public function status(): string
    {
        if ($this->revoked_at !== null) {
            return 'revoked';
        }

        return $this->token_hash === null ? 'unpaired' : 'paired';
    }
}
