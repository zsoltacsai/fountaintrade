<?php

declare(strict_types=1);

namespace FountainTrade\Core\Legal;

use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Models\TenantProfile;

final readonly class TenantLegalDetails
{
    /**
     * @return array<string, string>
     */
    public function forTenant(int $tenantId): array
    {
        $tenant = Tenant::query()->withTrashed()->find($tenantId);
        $profile = TenantProfile::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->first();

        if ($tenant === null || $profile === null) {
            return [];
        }

        $street = implode(' ', array_filter([
            $profile->headquarters_street_name,
            $profile->headquarters_street_type,
            $profile->headquarters_house_number,
        ]));

        $address = implode(', ', array_filter([
            $profile->headquarters_postal_code,
            $profile->headquarters_city,
            $street,
            $profile->headquarters_country,
        ]));

        return array_filter([
            'legal_name' => (string) $profile->legal_name,
            'address' => $address,
            'tax_number' => (string) $profile->tax_number,
            'contact_email' => (string) $profile->contact_email,
            'contact_phone' => (string) $profile->contact_phone,
        ], static fn (string $value): bool => $value !== '');
    }
}
