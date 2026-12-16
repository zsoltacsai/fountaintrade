<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Tests\Concerns;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Entitlements\Entitlements;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfileRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Models\OwnSeries;
use FountainTrade\InvoicingOwn\Numbering\OwnSeriesManager;
use FountainTrade\InvoicingOwn\Tests\Fakes\StaticCountryProfileRegistry;
use FountainTrade\InvoicingOwn\Tests\Fakes\StubCountryProfile;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithTenants;

trait PreparesOwnInvoicer
{
    use InteractsWithTenants;

    /**
     * @var array<int, int>
     */
    protected array $issuingUsers = [];

    /**
     * @param  list<InvoiceCountryProfile>|null  $profiles
     */
    protected function useProfiles(?array $profiles = null): void
    {
        Storage::fake('s3');
        config(['invoicing-own.pdf_download_hardened' => true]);
        $this->app->make('translator')->addLines([
            'stub.invoice.title' => 'Stub számla',
            'stub.legal.footer' => 'Stub kötelező jogi szöveg',
        ], 'hu');

        $this->app->instance(
            InvoiceCountryProfileRegistry::class,
            new StaticCountryProfileRegistry($profiles ?? [new StubCountryProfile('HU')]),
        );
    }

    /**
     * @param  list<InvoiceCountryProfile>|null  $profiles
     * @return array{0: int, 1: User}
     */
    protected function readyTenant(?string $prefix = 'FT', ?array $profiles = null, bool $activate = true): array
    {
        $this->useProfiles($profiles);
        $this->enableFeature('invoicing-own.provider');
        config(['invoicing-own.issuance_enabled' => true]);
        [$tenantId, $owner] = $this->tenantWithMember();
        $this->actAsTenant($tenantId);
        Artisan::call('ft:plans:seed');
        $entitlements = $this->app->make(Entitlements::class);
        $entitlements->assignPlanForTenant($tenantId, 'business');
        $entitlements->setLimitOverrideForTenant($tenantId, (string) config('invoicing-own.quota.monthly_limit_key'), null);

        if ($activate) {
            $this->app->make(OwnInvoicerActivation::class)->activate($owner, 'password', $this->allDeclarations(), null, null);
        }

        if ($prefix !== null) {
            $this->app->make(OwnSeriesManager::class)->openSeries($owner->id, $prefix, null, (int) CarbonImmutable::now('Europe/Budapest')->format('Y'), null);
        }

        $this->issuingUsers[$tenantId] = $owner->id;

        return [$tenantId, $owner];
    }

    protected function openSeriesRow(): OwnSeries
    {
        return OwnSeries::query()->whereNull('closed_at')->firstOrFail();
    }

    /**
     * @return list<string>
     */
    protected function allDeclarations(): array
    {
        /** @var list<string> $declarations */
        $declarations = config('invoicing-own.declarations');

        return $declarations;
    }

    protected function insertInvoiceRow(int $tenantId, string $operationKey, ?ConnectionInterface $connection = null, string $status = 'uncertain'): int
    {
        return (int) ($connection ?? DB::connection())->table('invoicing_invoices')->insertGetId([
            'tenant_id' => $tenantId,
            'status' => $status,
            'buyer_name' => 'Test Buyer',
            'buyer_country_code' => 'HU',
            'currency_code' => 'HUF',
            'net_total' => 15,
            'vat_total' => 4,
            'gross_total' => 19,
            'provider_code' => 'own',
            'operation_key' => $operationKey,
            'invoice_date' => CarbonImmutable::now('Europe/Budapest')->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function insertDraftInvoice(int $tenantId, int $lineCount = 2): int
    {
        $invoiceId = $this->insertInvoiceRow($tenantId, 'draft-'.bin2hex(random_bytes(6)), null, 'draft');
        DB::table('invoicing_invoices')->where('id', $invoiceId)->update(['operation_key' => null, 'provider_code' => 'own']);

        for ($index = 1; $index <= $lineCount; $index++) {
            DB::table('invoicing_invoice_lines')->insert([
                'tenant_id' => $tenantId,
                'invoice_id' => $invoiceId,
                'description' => 'Draft line '.$index,
                'quantity' => '1.000',
                'unit_price_net' => 5,
                'vat_rate_basis_points' => 2700,
                'net_total' => 5,
                'vat_total' => 1,
                'gross_total' => 6,
                'unit' => 'db',
                'vat_rate_code' => 'HU_STANDARD',
                'vat_treatment' => 'standard',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $invoiceId;
    }

    protected function insertRawDocument(int $tenantId, int $seriesId, int $sequence, ?string $sha = null, ?ConnectionInterface $connection = null): void
    {
        $connection ??= DB::connection();
        $key = sprintf('raw-%d-%d-%d', $tenantId, $seriesId, $sequence).bin2hex(random_bytes(4));
        $invoiceId = $this->insertInvoiceRow($tenantId, $key, $connection);
        $number = sprintf('RAW-%06d', $sequence);
        $payload = json_encode(['document' => ['number' => $number]], JSON_THROW_ON_ERROR);

        $connection->table('invoicing_own_documents')->insert([
            'tenant_id' => $tenantId,
            'invoice_id' => $invoiceId,
            'series_id' => $seriesId,
            'sequence_number' => $sequence,
            'document_number' => $number,
            'operation_key' => $key,
            'type' => 'normal',
            'profile_country_code' => 'HU',
            'profile_version' => '1.0.0',
            'issued_at' => now(),
            'invoice_date' => now()->toDateString(),
            'currency_code' => 'HUF',
            'net_total' => 15,
            'tax_total' => 4,
            'gross_total' => 19,
            'payload' => $payload,
            'payload_sha256' => $sha ?? hash('sha256', $payload),
            'created_at' => now(),
        ]);
    }

    /**
     * @param  list<InvoiceLineData>|null  $lines
     */
    protected function invoiceData(?string $sellerCountry = 'HU', int $id = 1, int $tenantId = 1, ?CarbonImmutable $invoiceDate = null, ?array $lines = null, ?int $netTotal = null, ?int $vatTotal = null, ?int $grossTotal = null, ?InvoiceStatus $status = null, InvoiceType $type = InvoiceType::Normal, ?int $originalInvoiceId = null, ?int $actorId = null, string $currencyCode = 'HUF'): InvoiceData
    {
        return new InvoiceData(
            id: $id,
            tenantId: $tenantId,
            status: $status ?? InvoiceStatus::Uncertain,
            buyerName: 'Test Buyer',
            buyerTaxNumber: null,
            buyerCountryCode: 'HU',
            buyerPostalCode: '6720',
            buyerCity: 'Szeged',
            buyerAddressLine: 'Test utca 1.',
            currencyCode: $currencyCode,
            netTotal: $netTotal ?? 15,
            vatTotal: $vatTotal ?? 4,
            grossTotal: $grossTotal ?? 19,
            note: null,
            actorId: $actorId ?? $this->issuingUsers[$tenantId] ?? 1,
            createdAt: CarbonImmutable::parse('2026-12-01T10:00:00+01:00'),
            updatedAt: CarbonImmutable::parse('2026-12-01T10:00:00+01:00'),
            lines: $lines ?? [
                new InvoiceLineData(1, 'Line one', '1', 5, 2700, 5, 2, 7, 'db', 'HU_STANDARD', VatTreatment::Standard),
                new InvoiceLineData(2, 'Line two', '1', 5, 2700, 5, 1, 6, 'db', 'HU_STANDARD', VatTreatment::Standard),
                new InvoiceLineData(3, 'Line three', '1', 5, 2700, 5, 1, 6, 'db', 'HU_STANDARD', VatTreatment::Standard),
            ],
            type: $type,
            originalInvoiceId: $originalInvoiceId,
            seller: $sellerCountry === null ? null : new InvoiceSellerSnapshot('Invoice Store Ltd.', null, 'company', '12345678-2-42', null, null, null, null, 'general', $sellerCountry, '6720', 'Szeged', 'Test utca', null, '1', null, null, null, '11111111-22222222-33333333', null, null, 'wire_transfer', 8),
            providerCode: 'own',
            invoiceDate: $invoiceDate ?? CarbonImmutable::today('Europe/Budapest'),
            fulfillmentDate: CarbonImmutable::today('Europe/Budapest'),
            dueDate: CarbonImmutable::today('Europe/Budapest')->addDays(8),
            paymentMethod: 'transfer',
            languageCode: 'hu',
        );
    }
}
