<?php

declare(strict_types=1);

if ($_SERVER['REQUEST_URI'] === '/health') {
    echo 'ok';

    return;
}

$dir = '/output/received';

if (! is_dir($dir)) {
    mkdir($dir, 0775, true);
}

$headers = [];

foreach ($_SERVER as $name => $value) {
    if (str_starts_with($name, 'HTTP_')) {
        $headers[strtolower(str_replace('_', '-', substr($name, 5)))] = $value;
    }
}

if (isset($_SERVER['CONTENT_TYPE'])) {
    $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
}

$entry = [
    'method' => $_SERVER['REQUEST_METHOD'],
    'uri' => $_SERVER['REQUEST_URI'],
    'received_at' => gmdate('c'),
    'headers' => $headers,
    'body' => file_get_contents('php://input'),
];

file_put_contents(sprintf('%s/%s-%s.json', $dir, gmdate('YmdHis'), bin2hex(random_bytes(3))), json_encode($entry, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

if (str_starts_with($_SERVER['REQUEST_URI'], '/fail')) {
    http_response_code(500);
    echo 'fail';

    return;
}

http_response_code(200);
echo 'ok';
