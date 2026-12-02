<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingBillingo\Models;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $buyer_fingerprint
 * @property string $partner_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class BillingoPartnerMapping extends Model
{
    use BelongsToTenant;

    protected $table = 'invoicing_billingo_partner_mappings';

    protected $fillable = [
        'buyer_fingerprint',
        'partner_id',
    ];
}
