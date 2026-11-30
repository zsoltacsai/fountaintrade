<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Http\Requests;

use FountainTrade\Core\Contracts\Tenancy\TenantContext;

trait NormalizesInventoryInput
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => $this->trimmed('code'),
            'name' => $this->trimmed('name'),
            'address_line1' => $this->trimmedOrNull('address_line1'),
            'address_line2' => $this->trimmedOrNull('address_line2'),
            'city' => $this->trimmedOrNull('city'),
            'postal_code' => $this->trimmedOrNull('postal_code'),
            'product_sku' => $this->trimmed('product_sku'),
            'quantity' => $this->trimmed('quantity'),
            'note' => $this->trimmedOrNull('note'),
        ]);
    }

    protected function currentTenantId(): int
    {
        return (int) (app(TenantContext::class)->currentTenantId() ?? 0);
    }

    private function trimmed(string $key): mixed
    {
        $value = $this->input($key);

        return is_string($value) ? trim($value) : $value;
    }

    private function trimmedOrNull(string $key): ?string
    {
        $value = $this->input($key);

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
