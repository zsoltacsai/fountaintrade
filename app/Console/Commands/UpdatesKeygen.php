<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

final class UpdatesKeygen extends Command
{
    private const string SPKI_ED25519_PREFIX = '302a300506032b6570032100';

    protected $signature = 'ft:updates:keygen {--public-key-file= : Write the public key (PEM) to this file instead of printing it}';

    protected $description = 'Generate the Ed25519 key pair that signs the update requests';

    public function handle(): int
    {
        $pair = sodium_crypto_sign_keypair();
        $secret = base64_encode(sodium_crypto_sign_secretkey($pair));
        $pem = "-----BEGIN PUBLIC KEY-----\n"
            .chunk_split(base64_encode((string) hex2bin(self::SPKI_ED25519_PREFIX).sodium_crypto_sign_publickey($pair)), 64, "\n")
            ."-----END PUBLIC KEY-----\n";

        $target = $this->option('public-key-file');

        if (is_string($target) && $target !== '') {
            if (file_put_contents($target, $pem) === false) {
                $this->error('The public key file could not be written.');

                return self::FAILURE;
            }

            $this->line('Public key written to '.$target);
        } else {
            $this->line($pem);
        }

        $this->line('UPDATE_REQUEST_SIGNING_KEY='.$secret);
        $this->warn('Store the secret key only in the production environment file; it is shown once.');

        return self::SUCCESS;
    }
}
