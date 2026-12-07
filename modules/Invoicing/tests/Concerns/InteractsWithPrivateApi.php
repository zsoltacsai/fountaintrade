<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Tests\Concerns;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiAccess;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiGrantData;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiIssuedToken;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiMode;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiScope;

trait InteractsWithPrivateApi
{
    use InteractsWithInvoiceTenants;

    protected const string API = '/api/private/v1';

    protected function enablePrivateApi(): void
    {
        $this->enableFeature('invoicing.private-api');
    }

    protected function access(): PrivateApiAccess
    {
        return $this->app->make(PrivateApiAccess::class);
    }

    protected function administrator(): User
    {
        return User::factory()->create();
    }

    /**
     * @param  list<string>  $scopes
     * @param  list<string>  $ipAllowlist
     * @param  list<string>  $ceiling
     * @return array{tenantId: int, user: User, grant: PrivateApiGrantData, issued: PrivateApiIssuedToken, raw: string}
     */
    protected function serviceAccess(
        SystemRole $role = SystemRole::Manager,
        array $scopes = [],
        string $clientKey = 'shop-1',
        array $ipAllowlist = [],
        ?int $tenantId = null,
        ?User $user = null,
        ?int $grantId = null,
        array $ceiling = [],
        PrivateApiMode $mode = PrivateApiMode::Live,
    ): array {
        if ($tenantId === null) {
            [$tenantId, $user] = $this->tenantWithMember($role);
        }

        $scopes = $scopes === [] ? PrivateApiScope::defaults() : $scopes;
        $administrator = $this->administrator();
        $grant = $grantId !== null
            ? $this->access()->grant($grantId)
            : $this->access()->createGrant(
                administratorId: $administrator->id,
                userId: $user->id,
                tenantId: $tenantId,
                scopeCeiling: $ceiling === [] ? PrivateApiScope::values() : $ceiling,
                expiresAt: CarbonImmutable::now()->addDays(30),
                reason: 'Integration test',
                dailyIssueLimit: 200,
                mode: $mode,
            );
        $issued = $this->access()->createToken(
            grantId: $grant->id,
            administratorId: $administrator->id,
            name: 'Test token',
            clientKey: $clientKey,
            scopes: $scopes,
            ipAllowlist: $ipAllowlist,
            expiresAt: $grant->expiresAt,
        );

        return ['tenantId' => $tenantId, 'user' => $user, 'grant' => $grant, 'issued' => $issued, 'raw' => $issued->reveal()];
    }

    /**
     * @return array<string, string>
     */
    protected function bearer(string $token, ?string $idempotencyKey = null): array
    {
        return array_filter([
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
            'Idempotency-Key' => $idempotencyKey,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function apiPayload(array $overrides = []): array
    {
        return array_replace([
            'external_reference' => 'order-'.bin2hex(random_bytes(4)),
            'currency' => 'HUF',
            'buyer_name' => 'Example Customer Kft.',
            'buyer_country_code' => 'HU',
            'buyer_postal_code' => '1051',
            'buyer_city' => 'Budapest',
            'buyer_address_line' => 'Example utca 1.',
            'lines' => [[
                'description' => 'Consulting',
                'quantity' => '2',
                'unit_price' => '1000',
                'vat_rate_bp' => 2700,
            ]],
        ], $overrides);
    }

    protected function idempotencyKey(): string
    {
        return 'idem-'.bin2hex(random_bytes(10));
    }
}
