<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Invoices;

use FountainTrade\Invoicing\Contracts\InvoiceProvider;
use FountainTrade\Invoicing\Contracts\InvoiceProviderAvailability;
use FountainTrade\Invoicing\Contracts\InvoiceProviderRegistry;
use FountainTrade\Invoicing\Contracts\LegacyProviderPolicy;
use LogicException;

final readonly class ConfiguredInvoiceProviderRegistry implements InvoiceProviderRegistry
{
    public function __construct(private LegacyProviderPolicy $legacy) {}

    /**
     * @return list<string>
     */
    public function availableCodes(): array
    {
        $codes = [];

        foreach (array_keys(config('invoicing.providers', [])) as $code) {
            if (! is_string($code)) {
                continue;
            }

            $provider = $this->find($code);

            if ($provider !== null && $this->availableForTenant($provider) && $this->legacy->selectable($code)) {
                $codes[] = $code;
            }
        }

        sort($codes);

        return $codes;
    }

    public function availableForTenant(InvoiceProvider $provider): bool
    {
        return ! $provider instanceof InvoiceProviderAvailability || $provider->isAvailableForCurrentTenant();
    }

    public function find(string $code): ?InvoiceProvider
    {
        if (preg_match('/^[a-z][a-z0-9._-]{1,63}$/', $code) !== 1) {
            return null;
        }

        $providerClass = config('invoicing.providers.'.$code);

        if (! is_string($providerClass) || ! class_exists($providerClass)) {
            return null;
        }

        $provider = app($providerClass);

        if (! $provider instanceof InvoiceProvider || $provider->code() !== $code) {
            throw new LogicException('Invoice provider registry entry is invalid.');
        }

        return $provider;
    }
}
