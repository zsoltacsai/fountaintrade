<?php

declare(strict_types=1);

namespace FountainTrade\Import\Services;

use Illuminate\Contracts\Config\Repository;

final readonly class KeyHasher
{
    public function __construct(private Repository $config) {}

    public function hash(int $tenantId, string $target, string $key): string
    {
        $secret = hash_hmac('sha256', 'import-key-hmac', (string) $this->config->get('app.key', ''));

        return hash_hmac('sha256', $tenantId.'|'.$target.'|'.$key, $secret);
    }
}
