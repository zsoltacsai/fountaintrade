<?php

declare(strict_types=1);

namespace FountainTrade\Customers\Privacy;

use FountainTrade\Core\Contracts\Privacy\ErasureOutcome;
use FountainTrade\Core\Contracts\Privacy\PersonalDataExport;
use FountainTrade\Core\Contracts\Privacy\TenantDataEraser;
use FountainTrade\Core\Contracts\Privacy\TenantPersonalDataSource;
use FountainTrade\Customers\Models\Customer;

final readonly class CustomerTenantData implements TenantDataEraser, TenantPersonalDataSource
{
    public function priority(): int
    {
        return CustomerPersonalDataEraser::PRIORITY;
    }

    public function collectForTenant(int $tenantId): PersonalDataExport
    {
        $records = [];

        Customer::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->each(function (Customer $customer) use (&$records): void {
                $records[] = [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'type' => $customer->type->value,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'tax_number' => $customer->tax_number,
                    'country_code' => $customer->country_code,
                    'postal_code' => $customer->postal_code,
                    'city' => $customer->city,
                    'address_line' => $customer->address_line,
                    'notes' => $customer->notes,
                    'active' => $customer->active,
                ];
            });

        return new PersonalDataExport('customers', $records);
    }

    public function eraseTenant(int $tenantId): ErasureOutcome
    {
        $anonymized = 0;

        Customer::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->each(function (Customer $customer) use (&$anonymized): void {
                $customer->forceFill([
                    'name' => '[anonymized #'.$customer->id.']',
                    'email' => null,
                    'phone' => null,
                    'tax_number' => null,
                    'tax_number_key' => null,
                    'tax_number_claim' => null,
                    'country_code' => null,
                    'postal_code' => null,
                    'city' => null,
                    'address_line' => null,
                    'notes' => null,
                    'active' => false,
                ]);

                if ($customer->isDirty()) {
                    $customer->saveQuietly();
                    $anonymized++;
                }
            });

        return new ErasureOutcome('customers', anonymized: $anonymized);
    }
}
