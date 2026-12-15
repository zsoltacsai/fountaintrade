<?php

declare(strict_types=1);

use FountainTrade\Core\Tenancy\InvitationException;
use FountainTrade\Core\Tenancy\TenantInvitationService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\DatabaseManager;

$root = dirname(__DIR__, 4);

require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

/** @var list<string> $arguments */
$arguments = $_SERVER['argv'];
[, $gate, $action] = $arguments;
$parameters = array_slice($arguments, 3);

$app->make(ExceptionHandler::class)->reportable(static function (Throwable $throwable): bool {
    fwrite(STDERR, get_class($throwable).': '.$throwable->getMessage()."\n");

    return false;
});

$setting = $app->make(DatabaseManager::class)->selectOne('SELECT @@innodb_snapshot_isolation AS enabled');

fwrite(STDOUT, 'ready '.(int) ($setting->enabled ?? -1)."\n");

while (! is_file($gate)) {
    usleep(500);
}

fwrite(STDOUT, "started\n");

try {
    if ($action === 'accept') {
        [$token] = $parameters;

        try {
            $app->make(TenantInvitationService::class)->accept($token, null, 'Race User', 'a-long-password-123', legalAccepted: true);
            fwrite(STDOUT, json_encode(['outcome' => 'accepted'], JSON_THROW_ON_ERROR)."\n");
        } catch (InvitationException $exception) {
            fwrite(STDOUT, json_encode(['outcome' => 'rejected', 'status' => $exception->statusCode()], JSON_THROW_ON_ERROR)."\n");
        }
    } else {
        [$command] = $parameters;
        $exit = $kernel->call($command);
        fwrite(STDOUT, json_encode(['exit' => $exit, 'output' => trim($kernel->output())], JSON_THROW_ON_ERROR)."\n");
    }
} catch (Throwable $throwable) {
    fwrite(STDERR, get_class($throwable).': '.$throwable->getMessage()."\n");
    exit(1);
}
