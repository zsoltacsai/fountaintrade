<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Vat\VatTreatment;
use FountainTrade\Invoicing\Contracts\BuyerTaxpayerStatus;
use FountainTrade\Invoicing\Contracts\InvoiceData;
use FountainTrade\Invoicing\Contracts\InvoiceLineData;
use FountainTrade\Invoicing\Contracts\InvoiceSellerSnapshot;
use FountainTrade\Invoicing\Contracts\InvoiceStatus;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingOwn\Documents\IssueOwnDocument;
use FountainTrade\InvoicingOwn\Documents\OwnIssueRefused;
use FountainTrade\InvoicingOwn\Pdf\DompdfRenderer;
use FountainTrade\InvoicingOwn\Pdf\OwnDocumentPdf;
use FountainTrade\InvoicingOwn\Pdf\PdfRenderer;
use FountainTrade\InvoicingOwn\Pdf\PdfRenderRequest;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 4);

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDriverName() === 'mariadb') {
    DB::statement('SET SESSION innodb_snapshot_isolation = ON');
}

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'];
[, $tenantId, $actorId, $gate, $count, $lineCount, $label] = $arguments;

$renderDurations = new ArrayObject;
$app->bind(PdfRenderer::class, static fn ($container): PdfRenderer => new class($container->make(DompdfRenderer::class), $renderDurations) implements PdfRenderer
{
    /**
     * @param  ArrayObject<int, int>  $durations
     */
    public function __construct(private readonly PdfRenderer $inner, private readonly ArrayObject $durations) {}

    public function name(): string
    {
        return $this->inner->name();
    }

    public function version(): string
    {
        return $this->inner->version();
    }

    public function render(PdfRenderRequest $request): string
    {
        $from = microtime(true);
        $bytes = $this->inner->render($request);
        $this->durations->append((int) round((microtime(true) - $from) * 1000));

        return $bytes;
    }
});

$app->make(ManagesTenantContext::class)->set($tenantId);
$issuer = $app->make(IssueOwnDocument::class);
$pdf = $app->make(OwnDocumentPdf::class);
$today = CarbonImmutable::today('Europe/Budapest');
$seller = new InvoiceSellerSnapshot('Eladó Kft.', null, 'company', '12345676-2-42', null, null, null, null, 'general', 'HU', '6720', 'Szeged', 'Test utca', null, '1', null, null, null, '11111111-22222222-33333333', null, null, 'wire_transfer', 8);

$lines = [];

for ($number = 1; $number <= (int) $lineCount; $number++) {
    $lines[] = new InvoiceLineData($number, 'Tétel '.$number, '1', 1000, 2700, 1000, 270, 1270, 'db', 'standard', VatTreatment::Standard);
}

$net = 1000 * (int) $lineCount;
$vat = 270 * (int) $lineCount;

fwrite(STDOUT, "ready\n");

while (! is_file($gate)) {
    usleep(500);
}

$issueDurations = [];
$pdfDurations = [];
$pdfFailures = [];
$started = microtime(true);

try {
    for ($index = 0; $index < (int) $count; $index++) {
        $key = $label.'-'.$index;
        $invoiceId = (int) DB::table('invoicing_invoices')->insertGetId([
            'tenant_id' => (int) $tenantId,
            'status' => 'uncertain',
            'buyer_name' => 'Vevő Zrt.',
            'buyer_country_code' => 'HU',
            'currency_code' => 'HUF',
            'net_total' => $net,
            'vat_total' => $vat,
            'gross_total' => $net + $vat,
            'provider_code' => 'own',
            'operation_key' => $key,
            'invoice_date' => $today->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $invoice = new InvoiceData(
            id: $invoiceId,
            tenantId: (int) $tenantId,
            status: InvoiceStatus::Uncertain,
            buyerName: 'Vevő Zrt.',
            buyerTaxNumber: '98765434-2-13',
            buyerCountryCode: 'HU',
            buyerPostalCode: '1051',
            buyerCity: 'Budapest',
            buyerAddressLine: 'Vevő utca 2.',
            currencyCode: 'HUF',
            netTotal: $net,
            vatTotal: $vat,
            grossTotal: $net + $vat,
            note: null,
            actorId: (int) $actorId,
            createdAt: CarbonImmutable::now(),
            updatedAt: CarbonImmutable::now(),
            lines: $lines,
            type: InvoiceType::Normal,
            originalInvoiceId: null,
            seller: $seller,
            providerCode: 'own',
            invoiceDate: $today,
            fulfillmentDate: $today,
            dueDate: $today->addDays(8),
            paymentMethod: 'transfer',
            languageCode: 'hu',
            buyerTaxpayerStatus: BuyerTaxpayerStatus::DomesticTaxpayer,
        );

        $from = microtime(true);
        $document = $issuer->issue($invoice, $key);
        $issued = microtime(true);
        try {
            $pdf->complete($document->id);
        } catch (Throwable $failure) {
            $pdfFailures[] = get_class($failure).': '.substr($failure->getMessage(), 0, 160);
        }

        $issueDurations[] = (int) round(($issued - $from) * 1000);
        $pdfDurations[] = (int) round((microtime(true) - $issued) * 1000);
    }
} catch (Throwable $throwable) {
    $detail = $throwable instanceof OwnIssueRefused ? ' reason='.$throwable->reason.' details='.implode(',', $throwable->details) : '';
    fwrite(STDERR, get_class($throwable).': '.$throwable->getMessage().$detail."\n");
    exit(1);
}

fwrite(STDOUT, json_encode([
    'label' => $label,
    'issue_ms' => $issueDurations,
    'pdf_ms' => $pdfDurations,
    'pdf_failures' => $pdfFailures,
    'render_ms' => $renderDurations->getArrayCopy(),
    'elapsed_s' => round(microtime(true) - $started, 3),
    'peak_memory_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
], JSON_THROW_ON_ERROR)."\n");
