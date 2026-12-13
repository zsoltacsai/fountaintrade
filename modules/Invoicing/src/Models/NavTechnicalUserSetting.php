<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property array<string, string> $credentials
 * @property Carbon|null $credentials_changed_at
 * @property Carbon|null $credentials_verified_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['credentials', 'credentials_changed_at', 'credentials_verified_at'])]
#[Hidden(['credentials'])]
final class NavTechnicalUserSetting extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicing_nav_technical_user_settings';

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'credentials_changed_at' => 'datetime',
            'credentials_verified_at' => 'datetime',
        ];
    }
}
