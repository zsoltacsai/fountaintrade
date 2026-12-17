<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Invoicing\Contracts\InvalidInvoice;
use FountainTrade\Invoicing\Contracts\InvoiceProviderCredentials;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\InvoiceProviderSettingsDirectory;
use FountainTrade\Invoicing\Contracts\LegacyProviderPolicy;
use FountainTrade\Invoicing\Models\InvoiceProviderSetting;
use SensitiveParameter;

final readonly class EloquentInvoiceProviderSettingsDirectory implements InvoiceProviderSettingsDirectory
{
    public function __construct(private InvoiceProviderRegistry $providers, private LegacyProviderPolicy $legacy) {}

    public function currentProviderCode(): ?string
    {
        $code = InvoiceProviderSetting::query()->value('active_provider_code');

        return is_string($code) ? $code : null;
    }

    public function credentialsFor(string $providerCode): ?InvoiceProviderCredentials
    {
        $setting = InvoiceProviderSetting::query()->first();
        $credentials = $setting?->credentials_by_provider[$providerCode] ?? null;

        if (! is_array($credentials)) {
            return null;
        }

        return new InvoiceProviderCredentials($providerCode, $credentials);
    }

    public function select(
        string $providerCode,
        #[SensitiveParameter] array $credentials,
    ): void {
        if ($this->providers->find($providerCode) === null || ! $this->legacy->selectable($providerCode)) {
            throw InvalidInvoice::providerUnavailable();
        }

        $setting = InvoiceProviderSetting::query()->firstOrNew();
        $credentialsByProvider = $setting->credentials_by_provider ?? [];
        $credentialsByProvider[$providerCode] = [
            ...($credentialsByProvider[$providerCode] ?? []),
            ...$credentials,
        ];

        $setting->forceFill([
            'active_provider_code' => $providerCode,
            'credentials_by_provider' => $credentialsByProvider,
        ])->save();
    }

    public function configuredProviderCodes(): array
    {
        $credentialsByProvider = InvoiceProviderSetting::query()->value('credentials_by_provider') ?? [];
        $codes = [];

        foreach (array_keys($credentialsByProvider) as $code) {
            if (is_string($code)) {
                $codes[] = $code;
            }
        }

        sort($codes);

        return $codes;
    }
}
