<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests;

use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\InvoicingOwn\Console\VerifyOwnDocuments;
use FountainTrade\InvoicingOwn\Models\OwnSeries;
use FountainTrade\InvoicingOwn\Providers\OwnInvoiceProvider;
use FountainTrade\InvoicingOwn\Tests\Concerns\PreparesOwnInvoicer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

final class VerifyOwnDocumentsTest extends TestCase
{
    use PreparesOwnInvoicer;
    use RefreshDatabase;

    public function test_it_passes_for_documents_issued_through_the_provider(): void
    {
        [$tenantId] = $this->readyTenant();

        foreach (range(1, 3) as $index) {
            $invoiceId = $this->insertInvoiceRow($tenantId, 'ok-'.$index);
            $this->app->make(OwnInvoiceProvider::class)->issue(
                $this->invoiceData(id: $invoiceId, tenantId: $tenantId),
                new InvoiceProviderCredentials('own', []),
                'ok-'.$index,
            );
        }

        $this->assertSame(0, Artisan::call(VerifyOwnDocuments::NAME));
        $this->assertSame(0, Artisan::call(VerifyOwnDocuments::NAME, ['--tenant' => (string) $tenantId]));
    }

    public function test_it_passes_for_an_empty_installation(): void
    {
        $this->assertSame(0, Artisan::call(VerifyOwnDocuments::NAME));
    }

    public function test_a_tampered_digest_makes_it_fail(): void
    {
        [$tenantId] = $this->readyTenant();
        $seriesId = $this->openSeriesRow()->id;
        $this->insertRawDocument($tenantId, $seriesId, 1);
        $this->insertRawDocument($tenantId, $seriesId, 2, str_repeat('0', 64));
        OwnSeries::query()->update(['next_sequence' => 3]);

        $this->assertSame(1, Artisan::call(VerifyOwnDocuments::NAME));
    }

    public function test_a_missing_sequence_number_makes_it_fail(): void
    {
        [$tenantId] = $this->readyTenant();
        $seriesId = $this->openSeriesRow()->id;
        $this->insertRawDocument($tenantId, $seriesId, 1);
        $this->insertRawDocument($tenantId, $seriesId, 3);
        OwnSeries::query()->update(['next_sequence' => 4]);

        $this->assertSame(1, Artisan::call(VerifyOwnDocuments::NAME));
    }

    public function test_a_counter_that_does_not_follow_the_last_number_makes_it_fail(): void
    {
        [$tenantId] = $this->readyTenant();
        $this->insertRawDocument($tenantId, $this->openSeriesRow()->id, 1);

        $this->assertSame(1, Artisan::call(VerifyOwnDocuments::NAME));
    }

    public function test_the_tenant_option_limits_the_check_and_must_be_numeric(): void
    {
        [$tenantA] = $this->readyTenant();
        $this->insertRawDocument($tenantA, $this->openSeriesRow()->id, 1, str_repeat('0', 64));
        OwnSeries::query()->update(['next_sequence' => 2]);
        [$tenantB] = $this->readyTenant();

        $this->assertSame(0, Artisan::call(VerifyOwnDocuments::NAME, ['--tenant' => (string) $tenantB]));
        $this->assertSame(1, Artisan::call(VerifyOwnDocuments::NAME, ['--tenant' => (string) $tenantA]));
        $this->assertSame(2, Artisan::call(VerifyOwnDocuments::NAME, ['--tenant' => 'abc']));
    }
}
