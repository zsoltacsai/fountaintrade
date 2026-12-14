<?php

declare(strict_types=1);

use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\InvoicingOwn\Pdf\OwnDocumentPdf;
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
[, $tenantId, $gate, $documentId] = $arguments;

$app->make(ManagesTenantContext::class)->set($tenantId);
$pdf = $app->make(OwnDocumentPdf::class);

fwrite(STDOUT, "ready\n");

while (! is_file($gate)) {
    usleep(500);
}

try {
    fwrite(STDOUT, $pdf->complete((int) $documentId)->value."\n");
} catch (Throwable $throwable) {
    fwrite(STDERR, get_class($throwable).': '.$throwable->getMessage()."\n");
    exit(1);
}
