<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionBlocked;
use FountainTrade\ReceiptData\Services\ReceiptSubmissionRunner;
use FountainTrade\ReceiptData\Services\ReceiptSubmissionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

$root = dirname(__DIR__, 4);

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$setting = DB::selectOne('SELECT @@innodb_snapshot_isolation AS enabled');

if ($setting === null || (int) $setting->enabled !== 1) {
    fwrite(STDERR, "snapshot isolation is not enabled\n");
    exit(2);
}

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'];
[, $mode, $tenantId, $gate, $value, $marker, $holdMicroseconds] = array_pad($arguments, 7, '0');

$app->make(ManagesTenantContext::class)->set($tenantId);
Queue::fake();

$token = static fn () => Http::response('<AuthTokenResponse xmlns="http://schemas.nav.gov.hu/NTCA/1.0/receipt"><token>race-token</token><validTo>'.(new DateTimeImmutable('+5 minutes'))->format('Y-m-d\TH:i:s.v\Z').'</validTo></AuthTokenResponse>');
$created = static fn () => Http::response('<CreateReceiptResponse xmlns="http://schemas.nav.gov.hu/NTCA/1.0/receipt"><resultCode>SUCCESS</resultCode><id>12345678_20261201_5</id></CreateReceiptResponse>');

Http::fake([
    '*/auth/token' => $token,
    '*/receipt/create' => static function () use ($created, $marker, $holdMicroseconds) {
        if ($marker !== '0') {
            touch($marker);
        }

        usleep((int) $holdMicroseconds);

        return $created();
    },
]);

fwrite(STDOUT, "ready\n");

while (! is_file($gate)) {
    usleep(200);
}

try {
    if ($mode === 'run') {
        $app->make(ReceiptSubmissionRunner::class)->run((int) $value);
        $sent = Http::recorded(static fn (Request $request): bool => str_ends_with($request->url(), '/receipt/create'))->count();
        fwrite(STDOUT, 'sent:'.$sent."\n");
    } else {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Europe/Budapest');
        $app->make(ReceiptSubmissionService::class)->submitAsSystem($date instanceof CarbonImmutable ? $date : CarbonImmutable::now());
        fwrite(STDOUT, "queued\n");
    }
} catch (ReceiptSubmissionBlocked $blocked) {
    fwrite(STDOUT, 'blocked:'.implode(',', $blocked->requirements)."\n");
} catch (Throwable $throwable) {
    fwrite(STDOUT, 'error:'.get_class($throwable)."\n");
    fwrite(STDERR, $throwable->getMessage()."\n");
}
