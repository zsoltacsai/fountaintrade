<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

use SensitiveParameter;

interface InvoiceProviderSettingsDirectory
{
    public function currentProviderCode(): ?string;

    public function credentialsFor(string $providerCode): ?InvoiceProviderCredentials;

    /**
     * @param  array<string, string>  $credentials
     */
    public function select(
        string $providerCode,
        #[SensitiveParameter] array $credentials,
    ): void;

    /**
     * @return list<string>
     */
    public function configuredProviderCodes(): array;
}
