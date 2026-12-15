<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Invoicing\Contracts\Country\NumberingRules;
use FountainTrade\Invoicing\Contracts\InvoiceOperation;
use FountainTrade\InvoicingOwn\Documents\OwnDocumentInput;
use FountainTrade\InvoicingOwn\Documents\OwnDocumentWriter;
use FountainTrade\InvoicingOwn\Quota\OwnInvoiceQuota;
use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__, 4);

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'];
[, $tenantId, $gate, $invoiceIds, $label] = $arguments;

$app->make(ManagesTenantContext::class)->set($tenantId);
$quota = $app->make(OwnInvoiceQuota::class);
$writer = $app->make(OwnDocumentWriter::class);

fwrite(STDOUT, "ready\n");

while (! is_file($gate)) {
    usleep(500);
}

$issued = 0;

try {
    foreach (explode(',', $invoiceIds) as $invoiceId) {
        $input = new OwnDocumentInput(
            invoiceId: (int) $invoiceId,
            operationKey: $label.'-'.$invoiceId,
            issueDate: CarbonImmutable::today('Europe/Budapest'),
            issuedAt: CarbonImmutable::now(),
            fulfillmentDate: null,
            dueDate: null,
            currencyCode: 'HUF',
            netTotal: 15,
            taxTotal: 4,
            grossTotal: 19,
            profileCountryCode: 'HU',
            profileVersion: '1.0.0',
            numbering: new NumberingRules(true, '/^[A-Z0-9-]+$/', 50, true),
            templateVersion: '1.0.0',
            renderer: 'dompdf',
            rendererVersion: '3.1.6',
            appearance: 'electronic',
            body: ['totals' => ['net' => 15, 'tax' => 4, 'gross' => 19]],
        );

        $quota->admit(InvoiceOperation::Issue, static fn () => $writer->write($input));
        $issued++;
    }
} catch (Throwable $throwable) {
    fwrite(STDERR, get_class($throwable).': '.$throwable->getMessage()."\n");
    exit(1);
}

fwrite(STDOUT, "issued {$issued}\n");
