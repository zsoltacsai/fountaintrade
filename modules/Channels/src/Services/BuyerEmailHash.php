<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

use Illuminate\Contracts\Config\Repository;

final readonly class BuyerEmailHash
{
    public function __construct(private Repository $config) {}

    public function for(int $tenantId, ?string $email): ?string
    {
        $normalized = $email === null ? '' : mb_strtolower(trim($email));

        if ($normalized === '') {
            return null;
        }

        return hash_hmac('sha256', $normalized, hash('sha256', 'channels.buyer-email|'.$tenantId.'|'.(string) $this->config->get('app.key')));
    }

    /**
     * @param  array<string, mixed>|null  $buyer
     */
    public function emailOf(?array $buyer): ?string
    {
        foreach (['billing_email', 'shipping_email'] as $key) {
            $value = $buyer[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }
}
