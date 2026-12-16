<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Features\FeatureFlagService;
use FountainTrade\ReceiptData\Contracts\ReceiptSubmissionBlocked;
use FountainTrade\ReceiptData\Services\BuildReceiptDataReport;
use FountainTrade\ReceiptData\Services\ReceiptSubmissionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
[, $tenantId, $gate, $built, $day] = array_pad($arguments, 5, '0');

$app->make(ManagesTenantContext::class)->set($tenantId);
Queue::fake();
config(['receipt-data.production_enabled' => true]);

$date = CarbonImmutable::createFromFormat('!Y-m-d', $day, 'Europe/Budapest');
$report = $app->make(BuildReceiptDataReport::class)->forDate($date instanceof CarbonImmutable ? $date : CarbonImmutable::now(), true);
touch($built);
fwrite(STDOUT, "built\n");

while (! is_file($gate)) {
    usleep(200);
}

Cache::flush();
$app->forgetInstance(FeatureFlagService::class);

try {
    (new ReflectionMethod(ReceiptSubmissionService::class, 'enqueue'))->invoke($app->make(ReceiptSubmissionService::class), $report, null, false, true);
    fwrite(STDOUT, "queued\n");
} catch (ReceiptSubmissionBlocked $blocked) {
    fwrite(STDOUT, 'blocked:'.implode(',', $blocked->requirements)."\n");
} catch (Throwable $throwable) {
    fwrite(STDOUT, 'error:'.get_class($throwable)."\n");
    fwrite(STDERR, $throwable->getMessage()."\n");
}
