<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Contracts;

use SensitiveParameter;

interface AuthorizeLinkConnector
{
    public function authorizeUrl(string $baseUrl, #[SensitiveParameter] string $pairingToken, string $callbackUrl, string $returnUrl): string;

    /**
     * @param  array<array-key, mixed>  $payload
     * @return array<string, string>|null
     */
    public function credentialsFromCallback(#[SensitiveParameter] array $payload): ?array;
}
