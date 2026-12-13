<?php

declare(strict_types=1);

[, $input, $target] = $argv;

$secret = 'fixture-webhook-secret';
$replacements = [
    'https://localhost:18443' => 'https://shop.example.test',
    'https:\/\/localhost:18443' => 'https:\/\/shop.example.test',
];

function sanitize(string $text, array $replacements): string
{
    $text = strtr($text, $replacements);

    return preg_replace(['/ck_[0-9a-f]{40}/', '/cs_[0-9a-f]{40}/', '/wc_order_[A-Za-z0-9]+/'], ['ck_fixture', 'cs_fixture', 'wc_order_fixture'], $text);
}

function raw(string $input, string $name): array
{
    $status = (int) trim((string) file_get_contents("$input/raw/$name.status"));
    $body = (string) file_get_contents("$input/raw/$name.body");
    $headers = [];

    foreach (file("$input/raw/$name.headers", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if (str_contains($line, ': ') && in_array(strtolower(explode(': ', $line, 2)[0]), ['content-type', 'x-wp-total', 'x-wp-totalpages', 'allow', 'link', 'etag', 'last-modified'], true)) {
            [$key, $value] = explode(': ', $line, 2);
            $headers[strtolower($key)] = $value;
        }
    }

    return ['status' => $status, 'headers' => $headers, 'body' => json_decode($body, true)];
}

function write(string $target, string $name, array $data, array $replacements): void
{
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    file_put_contents("$target/$name.json", sanitize($json, $replacements)."\n");
}

function stripLinks(mixed $value): mixed
{
    if (! is_array($value)) {
        return $value;
    }

    unset($value['_links']);

    return array_map('stripLinks', $value);
}

function firstOf(array $body): array
{
    return array_is_list($body) ? $body[0] : $body;
}

$map = [
    'error_read_permission' => 'q1-products-read-with-write',
    'error_write_permission' => 'q1-write-with-read',
    'error_unauthenticated' => 'q1-products-read-noauth',
    'error_batch_limit' => 'q3-batch-101',
    'error_duplicate_sku' => 'q8-sku-duplicate',
    'error_decimal_stock' => 'q7-stock-decimal',
    'error_webhook_topic' => 'q4-create-bad-topic',
    'webhook_created' => 'q4-create',
    'webhook_disabled' => 'q4-fail-state-7',
    'webhook_secret_changed' => 'q4-get-after-secret',
];

foreach ($map as $name => $source) {
    $data = raw($input, $source);
    $data['body'] = stripLinks($data['body']);
    write($target, $name, $data, $replacements);
}

$products = raw($input, 'q8-meta-read');
$products['body'] = stripLinks($products['body']);
write($target, 'product_simple', $products, $replacements);

$list = raw($input, 'q3-sku-lookup');
$list['body'] = stripLinks($list['body']);
write($target, 'products_by_sku', $list, $replacements);

$noMatch = raw($input, 'q8-sku-filter-missing');
write($target, 'products_by_sku_empty', $noMatch, $replacements);

$batch = raw($input, 'q3-batch-mixed');
$batch['body'] = stripLinks($batch['body']);
write($target, 'products_batch_mixed', $batch, $replacements);

$variationBatch = raw($input, 'q3-variation-batch');
$variationBatch['body'] = stripLinks($variationBatch['body']);
write($target, 'variations_batch_mixed', $variationBatch, $replacements);

$order = raw($input, 'q5-order-one');
$order['body'] = stripLinks($order['body']);
write($target, 'order_processing', $order, $replacements);

$orders = raw($input, 'q5-orders');
$orders['body'] = array_map('stripLinks', array_slice($orders['body'], 0, 1));
write($target, 'orders_page', $orders, $replacements);

foreach (['general/woocommerce_currency' => 'q6-currency', 'tax/woocommerce_prices_include_tax' => 'q6-prices-include-tax', 'products/woocommerce_manage_stock' => 'q6-inventory-option'] as $name => $source) {
    $data = raw($input, $source);
    unset($data['body']['options'], $data['body']['_links']);
    write($target, 'settings_'.str_replace('/', '_', $name), $data, $replacements);
}

$status = raw($input, 'q1-system-status-with-read');
write($target, 'system_status_environment', ['status' => $status['status'], 'body' => ['environment' => array_intersect_key($status['body']['environment'], array_flip(['version', 'wp_version', 'php_version', 'site_url', 'home_url', 'https_enabled', 'external_object_cache']))]], $replacements);

$done = [];
$received = json_decode((string) file_get_contents("$input/received.json"), true) ?: [];

foreach ($received as $entry) {
    $headers = $entry['headers'];
    $entry['body'] = sanitize($entry['body'], $replacements);
    $topic = $headers['x-wc-webhook-topic'] ?? null;

    if ($topic === 'order.updated' && ! isset($done['delivery'])) {
        $headers['x-wc-webhook-signature'] = base64_encode(hash_hmac('sha256', $entry['body'], $secret, true));
        $headers['x-wc-webhook-delivery-id'] = 'fixturedeliveryid000000000000000001';
        $headers['x-wc-webhook-id'] = '1';
        unset($headers['host'], $headers['accept'], $headers['accept-encoding'], $headers['connection']);
        write($target, 'webhook_delivery_order_updated', ['secret' => $secret, 'headers' => $headers, 'raw_body' => $entry['body']], $replacements);
        $done['delivery'] = true;
    }

    if ($topic === null && ($entry['headers']['content-type'] ?? '') === 'application/x-www-form-urlencoded' && ! isset($done['ping'])) {
        unset($headers['host'], $headers['accept'], $headers['accept-encoding'], $headers['connection']);
        write($target, 'webhook_ping', ['headers' => $headers, 'raw_body' => 'webhook_id=1'], $replacements);
        $done['ping'] = true;
    }

    if (str_ends_with($entry['uri'], '/wc-callback') && ! isset($done['callback'])) {
        unset($headers['host'], $headers['accept'], $headers['accept-encoding'], $headers['via'], $headers['x-forwarded-for'], $headers['x-forwarded-host'], $headers['x-forwarded-proto']);
        $body = json_decode($entry['body'], true);
        $body['key_id'] = 1;
        write($target, 'authorize_callback', ['headers' => $headers, 'body' => $body], $replacements);
        $done['callback'] = true;
    }
}
