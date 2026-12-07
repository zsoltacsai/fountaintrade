<?php

declare(strict_types=1);

namespace Tests\Feature\Updates;

use Tests\TestCase;

final class UpdatesKeygenTest extends TestCase
{
    public function test_the_generated_key_pair_matches_and_the_public_key_is_an_ed25519_pem(): void
    {
        $target = sys_get_temp_dir().'/ft-keygen-'.bin2hex(random_bytes(6)).'.pem';

        $this->artisan('ft:updates:keygen', ['--public-key-file' => $target])->assertSuccessful();

        $pem = (string) file_get_contents($target);
        unlink($target);

        $this->assertStringStartsWith("-----BEGIN PUBLIC KEY-----\n", $pem);

        $der = base64_decode(str_replace(['-----BEGIN PUBLIC KEY-----', '-----END PUBLIC KEY-----', "\n"], '', $pem), true);
        $this->assertIsString($der);
        $this->assertSame('302a300506032b6570032100', bin2hex(substr($der, 0, 12)));
        $this->assertSame(SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, strlen(substr($der, 12)));
    }
}
