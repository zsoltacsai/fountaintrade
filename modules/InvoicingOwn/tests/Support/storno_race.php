<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Invoicing\Contracts\Country\NumberingRules;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\Invoicing\Contracts\InvoiceType;
use FountainTrade\InvoicingOwn\Documents\OwnCorrectionRequest;
use FountainTrade\InvoicingOwn\Documents\OwnDocumentInput;
use FountainTrade\InvoicingOwn\Documents\OwnDocumentWriter;
use FountainTrade\InvoicingOwn\Documents\OwnIssueRefused;
use FountainTrade\InvoicingOwn\Models\OwnDocument;
use FountainTrade\InvoicingOwn\Quota\OwnInvoiceQuota;
use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__, 4);

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'];
[, $tenantId, $gate, $originalInvoiceId, $stornoInvoiceId, $label] = $arguments;

$app->make(ManagesTenantContext::class)->set($tenantId);
$quota = $app->make(OwnInvoiceQuota::class);
$writer = $app->make(OwnDocumentWriter::class);

$original = OwnDocument::query()->where('invoice_id', (int) $originalInvoiceId)->firstOrFail();
$body = json_decode($original->payload, true, 64, JSON_THROW_ON_ERROR);
unset($body['document'], $body['correction']);
$body['type'] = 'storno';

foreach (['lines', 'vat_summary'] as $key) {
    foreach ($body[$key] as $index => $row) {
        foreach (['net', 'tax', 'gross'] as $field) {
            $body[$key][$index][$field] = -$row[$field];
        }
    }
}

$body['totals'] = ['net' => -(int) $body['totals']['net'], 'tax' => -(int) $body['totals']['tax'], 'gross' => -(int) $body['totals']['gross']];

$input = new OwnDocumentInput(
    invoiceId: (int) $stornoInvoiceId,
    operationKey: 'race-'.$label,
    issueDate: CarbonImmutable::today('Europe/Budapest'),
    issuedAt: CarbonImmutable::now(),
    fulfillmentDate: null,
    dueDate: null,
    currencyCode: 'HUF',
    netTotal: $body['totals']['net'],
    taxTotal: $body['totals']['tax'],
    grossTotal: $body['totals']['gross'],
    profileCountryCode: 'HU',
    profileVersion: '1.0.0',
    numbering: new NumberingRules(true, '/^[A-Z0-9-]+$/', 50, true),
    templateVersion: '1.0.0',
    renderer: 'dompdf',
    rendererVersion: '3.1.6',
    appearance: 'electronic',
    body: $body,
    correction: new OwnCorrectionRequest(InvoiceType::Storno, (int) $originalInvoiceId),
);

fwrite(STDOUT, "ready\n");

while (! is_file($gate)) {
    usleep(500);
}

try {
    $quota->admit(InvoiceOperation::Storno, static fn () => $writer->write($input));
    fwrite(STDOUT, "issued\n");
} catch (OwnIssueRefused $refused) {
    fwrite(STDOUT, 'refused '.$refused->reason."\n");
} catch (Throwable $throwable) {
    fwrite(STDERR, get_class($throwable).': '.$throwable->getMessage()."\n");
    exit(1);
}
