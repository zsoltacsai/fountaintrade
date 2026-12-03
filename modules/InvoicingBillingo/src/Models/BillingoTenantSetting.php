<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string|null $invoice_block_id
 * @property string|null $seller_bank_account_id
 * @property string|null $seller_verification_fingerprint
 * @property CarbonImmutable|null $seller_verified_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class BillingoTenantSetting extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicing_billingo_settings';

    protected $fillable = [
        'invoice_block_id',
        'seller_bank_account_id',
        'seller_verification_fingerprint',
        'seller_verified_at',
    ];

    protected function casts(): array
    {
        return ['seller_verified_at' => 'immutable_datetime'];
    }
}
