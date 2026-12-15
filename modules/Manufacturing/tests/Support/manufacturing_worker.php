<?php

declare(strict_types=1);

use App\Models\User;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Models\Completion;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Orders\CompletionInput;
use FountainTrade\Manufacturing\Orders\CompletionWriter;
use FountainTrade\Manufacturing\Orders\ReversalWriter;
use FountainTrade\Manufacturing\Services\BomWriter;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 4);

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'];
[, $tenantId, $userId, $gate, $action, $payload] = $arguments;
$data = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);

DB::statement('SET SESSION innodb_snapshot_isolation = ON');
$app->make(ManagesTenantContext::class)->set($tenantId);
Auth::setUser(User::query()->findOrFail((int) $userId));

fwrite(STDOUT, "ready\n");

while (! is_file($gate)) {
    usleep(300);
}

try {
    $result = match ($action) {
        'complete' => ['completion_id' => $app->make(CompletionWriter::class)->complete(
            ProductionOrder::query()->findOrFail($data['order_id']),
            new CompletionInput($data['key'], $data['good'], $data['scrap'] ?? '0'),
            (int) $userId,
        )->id],
        'reverse' => ['completion_id' => $app->make(ReversalWriter::class)->reverse(
            ProductionOrder::query()->findOrFail($data['order_id']),
            Completion::query()->findOrFail($data['completion_id']),
            $data['key'],
            'Concurrent reversal',
            (int) $userId,
        )->id],
        'activate' => ['bom_id' => $app->make(BomWriter::class)->activate(Bom::query()->findOrFail($data['bom_id']), (int) $userId)->id],
        default => throw new InvalidArgumentException('Unknown action '.$action),
    };

    fwrite(STDOUT, json_encode(['status' => 'ok'] + $result, JSON_THROW_ON_ERROR)."\n");
} catch (InvalidProduction $exception) {
    fwrite(STDOUT, json_encode(['status' => 'refused', 'reason' => $exception->reason], JSON_THROW_ON_ERROR)."\n");
} catch (Throwable $throwable) {
    fwrite(STDERR, get_class($throwable).': '.$throwable->getMessage()."\n");
    exit(1);
}
