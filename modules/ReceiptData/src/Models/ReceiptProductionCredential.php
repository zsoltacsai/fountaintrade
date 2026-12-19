<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property array<string, string> $credentials
 * @property Carbon|null $verified_at
 * @property int|null $saved_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['credentials'])]
#[Hidden(['credentials'])]
final class ReceiptProductionCredential extends Model
{
    use BelongsToTenant;

    protected $table = 'receipt_data_production_credentials';

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'verified_at' => 'datetime'];
    }
}
