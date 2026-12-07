<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property string $status
 * @property string $mode
 * @property list<string> $scope_ceiling
 * @property int $daily_issue_limit
 * @property CarbonImmutable $expires_at
 * @property string $reason
 * @property int|null $granted_by
 * @property CarbonImmutable|null $revoked_at
 * @property int|null $revoked_by
 * @property string|null $revoke_reason
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'tenant_id',
    'user_id',
    'status',
    'mode',
    'scope_ceiling',
    'daily_issue_limit',
    'expires_at',
    'reason',
    'granted_by',
    'revoked_at',
    'revoked_by',
    'revoke_reason',
])]
final class PrivateApiGrant extends Model
{
    public const string ACTIVE = 'active';

    public const string REVOKED = 'revoked';

    protected $table = 'invoicing_api_grants';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scope_ceiling' => 'array',
            'daily_issue_limit' => 'integer',
            'expires_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<PrivateApiToken, $this>
     */
    public function tokens(): HasMany
    {
        return $this->hasMany(PrivateApiToken::class, 'grant_id')->orderBy('id');
    }

    public function isLive(): bool
    {
        return $this->mode === PrivateApiMode::Live->value;
    }

    public function isUsable(): bool
    {
        return $this->status === self::ACTIVE && $this->expires_at->isFuture();
    }
}
