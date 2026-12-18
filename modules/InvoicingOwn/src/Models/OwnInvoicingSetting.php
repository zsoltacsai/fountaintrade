<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string|null $profile_country_code
 * @property string|null $profile_version
 * @property CarbonImmutable|null $activated_at
 * @property int|null $activated_by
 * @property CarbonImmutable|null $deactivated_at
 * @property int|null $deactivated_by
 * @property string|null $declarations_version
 * @property list<string>|null $declarations
 * @property string|null $default_appearance
 * @property string|null $footer_text
 * @property string|null $logo_sha256
 * @property CarbonImmutable|null $issuance_blocked_at
 * @property string|null $issuance_block_reason
 */
final class OwnInvoicingSetting extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicing_own_settings';

    protected $fillable = [
        'profile_country_code',
        'profile_version',
        'activated_at',
        'activated_by',
        'deactivated_at',
        'deactivated_by',
        'declarations_version',
        'declarations',
        'default_appearance',
        'footer_text',
        'logo_sha256',
    ];

    public function isActive(): bool
    {
        return $this->activated_at !== null && $this->deactivated_at === null;
    }

    protected function casts(): array
    {
        return [
            'activated_at' => 'immutable_datetime',
            'deactivated_at' => 'immutable_datetime',
            'issuance_blocked_at' => 'immutable_datetime',
            'declarations' => 'array',
        ];
    }
}
