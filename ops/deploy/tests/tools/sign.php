<?php

declare(strict_types=1);

[, $mode, $keyFile, $argument] = $argv + [null, null, null, null];

if ($mode === 'keypair') {
    $pair = sodium_crypto_sign_keypair();
    $public = sodium_crypto_sign_publickey($pair);
    $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin('302a300506032b6570032100').$public), 64, "\n")."-----END PUBLIC KEY-----\n";
    file_put_contents($keyFile, base64_encode(sodium_crypto_sign_secretkey($pair)));
    file_put_contents($argument, $pem);

    exit(0);
}

$secret = base64_decode((string) file_get_contents((string) $keyFile), true);
echo base64_encode(sodium_crypto_sign_detached((string) file_get_contents((string) $argument), $secret));
