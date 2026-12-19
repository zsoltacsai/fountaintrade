<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int|null $approved_by
 * @property CarbonImmutable $approved_at
 * @property string $confirmed_with
 * @property int|null $revoked_by
 * @property CarbonImmutable|null $revoked_at
 */
#[Fillable(['approved_by', 'approved_at', 'confirmed_with', 'revoked_by', 'revoked_at'])]
final class ReceiptProductionApproval extends Model
{
    use BelongsToTenant;

    protected $table = 'receipt_data_production_approvals';

    protected function casts(): array
    {
        return [
            'approved_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
