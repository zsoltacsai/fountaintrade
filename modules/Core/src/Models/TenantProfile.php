<?php

declare(strict_types=1);

namespace FountainTrade\Core\Models;

use FountainTrade\Core\Contracts\Tenancy\BelongsToTenant;
use FountainTrade\Core\Contracts\Tenancy\CompanyType;
use FountainTrade\Core\Contracts\Tenancy\PaymentMethod;
use FountainTrade\Core\Contracts\Tenancy\VatStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property CompanyType $company_type
 * @property string $legal_name
 * @property string|null $short_name
 * @property string|null $tax_number
 * @property string|null $group_tax_number
 * @property string|null $eu_vat_number
 * @property string|null $registration_number
 * @property string|null $statistical_code
 * @property VatStatus $vat_status
 * @property string $headquarters_country
 * @property string $headquarters_postal_code
 * @property string $headquarters_city
 * @property string $headquarters_street_name
 * @property string|null $headquarters_street_type
 * @property string|null $headquarters_house_number
 * @property string|null $headquarters_state
 * @property string|null $mailing_address
 * @property string|null $bank_name
 * @property string|null $bank_account
 * @property string|null $iban
 * @property string|null $swift
 * @property string $contact_name
 * @property string $contact_email
 * @property string|null $contact_phone
 * @property string $invoice_notification_email
 * @property PaymentMethod $default_payment_method
 * @property int $default_payment_terms_days
 * @property string $timezone
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Tenant $tenant
 */
#[Fillable([
    'company_type',
    'legal_name',
    'short_name',
    'tax_number',
    'group_tax_number',
    'eu_vat_number',
    'registration_number',
    'statistical_code',
    'vat_status',
    'headquarters_country',
    'headquarters_postal_code',
    'headquarters_city',
    'headquarters_street_name',
    'headquarters_street_type',
    'headquarters_house_number',
    'headquarters_state',
    'mailing_address',
    'bank_name',
    'bank_account',
    'iban',
    'swift',
    'contact_name',
    'contact_email',
    'contact_phone',
    'invoice_notification_email',
    'default_payment_method',
    'default_payment_terms_days',
    'timezone',
])]
final class TenantProfile extends Model
{
    use BelongsToTenant;

    protected $table = 'core_tenant_profiles';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'company_type' => CompanyType::class,
            'vat_status' => VatStatus::class,
            'default_payment_method' => PaymentMethod::class,
            'default_payment_terms_days' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
