<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $grant_id
 * @property int $tenant_id
 * @property string $key_id
 * @property string $secret_hash
 * @property string $name
 * @property string $client_key
 * @property list<string> $scopes
 * @property list<string>|null $ip_allowlist
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $last_used_at
 * @property string|null $last_used_ip
 * @property CarbonImmutable|null $revoked_at
 * @property int|null $revoked_by
 * @property int|null $rotated_from_id
 * @property int|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'grant_id',
    'tenant_id',
    'key_id',
    'secret_hash',
    'name',
    'client_key',
    'scopes',
    'ip_allowlist',
    'expires_at',
    'last_used_at',
    'last_used_ip',
    'revoked_at',
    'revoked_by',
    'rotated_from_id',
    'created_by',
])]
#[Hidden(['secret_hash'])]
final class PrivateApiToken extends Model
{
    protected $table = 'invoicing_api_tokens';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'ip_allowlist' => 'array',
            'expires_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<PrivateApiGrant, $this>
     */
    public function grant(): BelongsTo
    {
        return $this->belongsTo(PrivateApiGrant::class, 'grant_id');
    }

    public function isUsable(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }
}
