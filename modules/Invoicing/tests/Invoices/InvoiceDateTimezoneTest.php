<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Invoices;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Tenancy\TenantTimezone;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Invoices\DraftInvoices;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithInvoiceTenants;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

final class InvoiceDateTimezoneTest extends TestCase
{
    use InteractsWithInvoiceTenants;
    use RefreshDatabase;

    public function test_the_default_invoice_date_follows_the_timezone_of_the_tenant(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-11 03:00:00', 'UTC'));
        [$tenantId, $manager] = $this->tenantWithMember(SystemRole::Manager);
        $this->actAsTenant($tenantId);
        $this->app->instance(TenantTimezone::class, $this->timezone('America/New_York'));
        $rates = Mockery::mock(VatRateResolver::class);
        $rates->shouldReceive('find')
            ->withArgs(static fn (string $country, string $code, ?DateTimeInterface $date): bool => $date?->format('Y-m-d') === '2027-01-10')
            ->once()
            ->andReturn(new VatRateData('HU', 'standard', 'ÁFA', 'VAT', 2700, VatTreatment::Standard, CarbonImmutable::parse('2026-01-01')));
        $this->app->instance(VatRateResolver::class, $rates);

        $draft = $this->app->make(DraftInvoices::class)->create(
            ['buyer_name' => 'Kiss Anna', 'buyer_country_code' => 'HU', 'buyer_postal_code' => '1051', 'buyer_city' => 'Budapest', 'buyer_address_line' => 'Fő utca 1.'],
            [['description' => 'Consulting', 'quantity' => '1', 'unit_price' => '1000', 'vat_rate_bp' => 2700, 'vat_rate_code' => 'standard']],
            null,
            $manager->id,
        );

        $this->assertGreaterThan(0, $draft->id);
    }

    private function timezone(string $identifier): TenantTimezone
    {
        return new readonly class($identifier) implements TenantTimezone
        {
            public function __construct(private string $identifier) {}

            public function current(): string
            {
                return $this->identifier;
            }

            public function forTenant(int $tenantId): string
            {
                return $this->identifier;
            }

            public function isValid(string $identifier): bool
            {
                return true;
            }
        };
    }
}
