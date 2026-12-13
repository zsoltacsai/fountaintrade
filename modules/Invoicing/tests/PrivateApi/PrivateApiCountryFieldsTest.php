<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\PrivateApi;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatRateData;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\Invoicing\Models\Invoice;
use FountainTrade\Invoicing\Tests\Concerns\InteractsWithPrivateApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

final class PrivateApiCountryFieldsTest extends TestCase
{
    use InteractsWithPrivateApi;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enablePrivateApi();
        Queue::fake();
        $rates = Mockery::mock(VatRateResolver::class);
        $rates->shouldReceive('find')->andReturn(new VatRateData(
            'HU',
            'standard',
            'Általános forgalmi adó',
            'Standard rate',
            2700,
            VatTreatment::Standard,
            CarbonImmutable::parse('2026-01-01'),
        ));
        $this->app->instance(VatRateResolver::class, $rates);
    }

    public function test_the_service_api_accepts_the_new_buyer_and_document_fields_without_echoing_them(): void
    {
        $access = $this->serviceAccess();

        $response = $this->postJson(self::API.'/invoices', $this->apiPayload([
            'buyer_email' => 'anna@example.test',
            'buyer_eu_vat_number' => 'de123456789',
            'buyer_taxpayer_status' => 'domestic_taxpayer',
            'appearance' => 'paper',
            'cash_accounting' => true,
        ]), $this->bearer($access['raw'], $this->idempotencyKey()));

        $response->assertCreated();
        $this->assertStringNotContainsString('anna@example.test', (string) $response->getContent());

        $invoice = Invoice::withoutTenantScope()->findOrFail((int) $response->json('data.id'));
        $this->assertSame('anna@example.test', $invoice->buyer_email);
        $this->assertSame('DE123456789', $invoice->buyer_eu_vat_number);
        $this->assertSame('domestic_taxpayer', $invoice->buyer_taxpayer_status?->value);
        $this->assertSame(InvoiceAppearance::Paper, $invoice->appearance);
        $this->assertTrue($invoice->cash_accounting);
    }

    public function test_the_service_api_rejects_invalid_values_for_the_new_fields(): void
    {
        $access = $this->serviceAccess();

        foreach ([
            'buyer_email' => 'nope',
            'buyer_taxpayer_status' => 'company',
            'appearance' => 'fax',
            'cash_accounting' => 'maybe',
        ] as $field => $value) {
            $this->postJson(self::API.'/invoices', $this->apiPayload([$field => $value]), $this->bearer($access['raw'], $this->idempotencyKey()))
                ->assertStatus(422)
                ->assertJsonPath('error.details.'.$field, fn (mixed $reason): bool => is_string($reason) && $reason !== '');
        }

        $this->assertSame(0, Invoice::withoutTenantScope()->count());
    }
}
