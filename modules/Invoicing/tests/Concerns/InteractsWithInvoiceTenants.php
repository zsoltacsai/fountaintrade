<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Concerns;

use Tests\Concerns\InteractsWithTenants;

trait InteractsWithInvoiceTenants
{
    use InteractsWithTenants;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function invoicePayload(array $overrides = []): array
    {
        return array_replace([
            'buyer_name' => 'Kiss Anna',
            'buyer_tax_number' => null,
            'buyer_country_code' => 'HU',
            'buyer_postal_code' => '1051',
            'buyer_city' => 'Budapest',
            'buyer_address_line' => 'Fő utca 1.',
            'buyer_street' => 'Fő utca',
            'buyer_house_number' => '1.',
            'note' => 'Draft note',
            'lines' => [[
                'description' => 'Consulting',
                'quantity' => '1',
                'unit_price' => '1000',
                'vat_rate_bp' => 2700,
            ]],
        ], $overrides);
    }
}
