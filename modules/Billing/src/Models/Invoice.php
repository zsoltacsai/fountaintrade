<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $public_id
 * @property int $tenant_id
 * @property int $subscription_id
 * @property string $provider
 * @property string $provider_invoice_id
 * @property bool $livemode
 * @property Carbon|null $period_start
 * @property Carbon|null $period_end
 * @property string $currency
 * @property int $net_minor
 * @property int $tax_minor
 * @property int $gross_minor
 * @property string $tax_treatment
 * @property int $tax_rate_basis_points
 * @property string $customer_country
 * @property string|null $customer_vat_id
 * @property string|null $vies_ref
 * @property string $status
 * @property Carbon|null $paid_at
 * @property string|null $invoicing_invoice_id
 * @property string $invoice_request_key
 * @property bool $amount_mismatch
 * @property string|null $review_reason
 */
#[Fillable([
    'public_id', 'subscription_id', 'provider', 'provider_invoice_id', 'livemode', 'period_start', 'period_end',
    'currency', 'net_minor', 'tax_minor', 'gross_minor', 'tax_treatment', 'tax_rate_basis_points',
    'customer_country', 'customer_vat_id', 'vies_ref', 'status', 'paid_at', 'invoicing_invoice_id',
    'invoice_request_key', 'amount_mismatch', 'review_reason',
])]
final class Invoice extends Model
{
    use BelongsToTenant;

    public const string RECORDED = 'recorded';

    public const string TEST = 'test';

    public const string REVIEW = 'review';

    public const string MANUAL = 'manual';

    public const string DRAFTED = 'drafted';

    public const string ISSUED = 'issued';

    public const string UNCERTAIN = 'uncertain';

    public const string FAILED = 'failed';

    protected $table = 'billing_invoices';

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'livemode' => 'boolean',
            'amount_mismatch' => 'boolean',
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }
}
