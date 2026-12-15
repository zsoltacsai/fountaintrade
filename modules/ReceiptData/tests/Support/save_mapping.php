<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Vat\VatRateResolver;
use FountainTrade\ReceiptData\Services\BudapestCalendarDay;
use FountainTrade\ReceiptData\Services\NavVatCategoryMappings;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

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
[, $tenantIds, $gateDirectory, $categoryName, $navValidFrom] = $arguments;

$rate = $app->make(VatRateResolver::class)->resolve('HU', 'standard', BudapestCalendarDay::of(now()));
$mappings = $app->make(NavVatCategoryMappings::class);

fwrite(STDOUT, "ready\n");

foreach (explode(',', $tenantIds) as $tenantId) {
    while (! is_file($gateDirectory.'/'.$tenantId)) {
        usleep(200);
    }

    try {
        $saved = $mappings->save((int) $tenantId, $rate, $categoryName, CarbonImmutable::parse($navValidFrom, 'Europe/Budapest'), null);
        fwrite(STDOUT, $tenantId.':'.($saved ? 'saved' : 'conflict')."\n");
    } catch (Throwable $throwable) {
        fwrite(STDOUT, $tenantId.':'.get_class($throwable)."\n");
        fwrite(STDERR, $throwable->getMessage()."\n");
    }
}
