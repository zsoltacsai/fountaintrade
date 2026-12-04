<?php

declare(strict_types=1);

$host = getenv('DB_HOST') ?: 'mariadb-test';
$database = getenv('DB_DATABASE') ?: 'laravel';
$username = getenv('DB_USERNAME') ?: 'root';
$password = getenv('DB_PASSWORD') ?: 'test-only';
$pdo = new PDO(
    "mysql:host={$host};dbname={$database};charset=utf8mb4",
    $username,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);

$cleanup = static function () use ($pdo): void {
    $pdo->beginTransaction();
    $pdo->exec("DELETE FROM sessions WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'benchmark-%@example.com')");
    $pdo->exec("DELETE FROM inventory_adjustments WHERE tenant_id IN (SELECT id FROM tenants WHERE name LIKE 'Benchmark Tenant %')");
    $pdo->exec("DELETE FROM inventory_products WHERE sku LIKE 'BENCH-%'");
    $pdo->exec("DELETE FROM users WHERE email LIKE 'benchmark-%@example.com'");
    $pdo->exec("DELETE FROM tenants WHERE name LIKE 'Benchmark Tenant %'");
    $pdo->commit();
};

if (($argv[1] ?? null) === '--cleanup') {
    $cleanup();
    exit(0);
}

$seedHttp = ($argv[1] ?? null) === '--seed-http';
$cleanup();
$pdo->beginTransaction();
$now = date('Y-m-d H:i:s');
$passwordHash = $seedHttp
    ? password_hash('benchmark-password', PASSWORD_BCRYPT, ['cost' => 4])
    : 'benchmark-password-hash';
$tenantInsert = $pdo->prepare('INSERT INTO tenants (name, inventory_product_count, created_at, updated_at) VALUES (?, 0, ?, ?)');
$userInsert = $pdo->prepare('INSERT INTO users (tenant_id, name, email, email_verified_at, password, remember_token, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NULL, ?, ?)');
$productInsert = $pdo->prepare('INSERT INTO inventory_products (tenant_id, sku, name, quantity, created_at, updated_at) VALUES (?, ?, ?, 100, ?, ?)');

for ($index = 0; $index < 500; $index++) {
    $tenantInsert->execute(["Benchmark Tenant {$index}", $now, $now]);
    $tenantId = (int) $pdo->lastInsertId();
    $userInsert->execute([$tenantId, "Benchmark User {$index}", "benchmark-{$index}@example.com", $now, $passwordHash, $now, $now]);
    $productInsert->execute([$tenantId, "BENCH-{$index}", "Benchmark Product {$index}", $now, $now]);
}

$pdo->commit();

if ($seedHttp) {
    printf("seeded_http_tenants=500 login_password=benchmark-password\n");
    exit(0);
}

$products = $pdo->query("SELECT p.id, p.tenant_id, u.id AS user_id FROM inventory_products p JOIN tenants t ON t.id = p.tenant_id JOIN users u ON u.tenant_id = t.id WHERE p.sku LIKE 'BENCH-%' ORDER BY p.tenant_id")->fetchAll(PDO::FETCH_ASSOC);
$stockLock = $pdo->prepare('SELECT quantity FROM inventory_products WHERE tenant_id = ? AND id = ? FOR UPDATE');
$existingAdjustment = $pdo->prepare('SELECT id, quantity_delta, reason FROM inventory_adjustments WHERE tenant_id = ? AND inventory_product_id = ? AND idempotency_key = ? LIMIT 1');
$stockUpdate = $pdo->prepare('UPDATE inventory_products SET quantity = ?, updated_at = ? WHERE tenant_id = ? AND id = ?');
$adjustmentInsert = $pdo->prepare('INSERT INTO inventory_adjustments (tenant_id, inventory_product_id, user_id, quantity_delta, quantity_before, quantity_after, reason, idempotency_key, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
$latencies = [];
$started = hrtime(true);

foreach ($products as $product) {
    $requestStarted = hrtime(true);
    $tenantId = (int) $product['tenant_id'];
    $productId = (int) $product['id'];
    $userId = (int) $product['user_id'];
    $delta = -1;
    $reason = 'Synthetic benchmark';
    $key = "bench-{$tenantId}-{$productId}";
    $now = date('Y-m-d H:i:s');

    $pdo->beginTransaction();
    $stockLock->execute([$tenantId, $productId]);
    $quantityBefore = (int) $stockLock->fetchColumn();
    $existingAdjustment->execute([$tenantId, $productId, $key]);
    $existing = $existingAdjustment->fetch(PDO::FETCH_ASSOC);

    if ($existing === false) {
        $quantityAfter = $quantityBefore + $delta;
        $stockUpdate->execute([$quantityAfter, $now, $tenantId, $productId]);
        $adjustmentInsert->execute([$tenantId, $productId, $userId, $delta, $quantityBefore, $quantityAfter, $reason, $key, $now, $now]);
    }

    $pdo->commit();
    $latencies[] = hrtime(true) - $requestStarted;
}

$elapsed = hrtime(true) - $started;
sort($latencies);
$count = count($latencies);
$p50 = $latencies[intdiv($count, 2)] / 1_000_000;
$p95 = $latencies[intdiv($count * 95, 100)] / 1_000_000;
$throughput = $count / ($elapsed / 1_000_000_000);

printf(
    "runtime=php-pdo tenants=500 operations=%d elapsed_ms=%.2f throughput_ops_per_second=%.2f p50_ms=%.2f p95_ms=%.2f\n",
    $count,
    $elapsed / 1_000_000,
    $throughput,
    $p50,
    $p95
);

$pdo->beginTransaction();
$pdo->exec("DELETE FROM inventory_adjustments WHERE tenant_id IN (SELECT id FROM tenants WHERE name LIKE 'Benchmark Tenant %')");
$pdo->exec("UPDATE inventory_products SET quantity = 100 WHERE sku LIKE 'BENCH-%'");
$pdo->commit();
