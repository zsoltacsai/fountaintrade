<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string|null $active_provider_code
 * @property array<string, array<string, string>>|null $credentials_by_provider
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['active_provider_code', 'credentials_by_provider'])]
#[Hidden(['credentials_by_provider'])]
final class InvoiceProviderSetting extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicing_provider_settings';

    protected function casts(): array
    {
        return [
            'credentials_by_provider' => 'encrypted:array',
        ];
    }
}
