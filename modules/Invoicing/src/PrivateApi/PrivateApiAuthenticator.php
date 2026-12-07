<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Core\Contracts\Tenancy\TenantStatus;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiMode;
use FountainTrade\Invoicing\Models\PrivateApiGrant;
use FountainTrade\Invoicing\Models\PrivateApiToken;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

final readonly class PrivateApiAuthenticator
{
    private const string DUMMY_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    public function __construct(
        private TokenCodec $codec,
        private TenantDirectory $tenants,
        private GrantEligibility $eligibility,
        private ManagesTenantContext $context,
    ) {}

    public function authenticate(Request $request): PrivateApiPrincipal
    {
        $parsed = $this->codec->parse($request->headers->get('Authorization'));

        if ($parsed === null) {
            throw PrivateApiRejected::because('malformed_credentials');
        }

        $token = PrivateApiToken::query()->where('key_id', $parsed['keyId'])->first();
        $storedHash = $token instanceof PrivateApiToken ? $token->secret_hash : self::DUMMY_HASH;
        $matches = hash_equals($storedHash, $this->codec->hash($parsed['secret']));

        if ($token === null || ! $matches) {
            throw PrivateApiRejected::because('unknown_or_wrong_token');
        }

        if (! $token->isUsable()) {
            throw PrivateApiRejected::because('token_inactive');
        }

        $grant = PrivateApiGrant::query()->find($token->grant_id);

        if ($grant === null || ! $grant->isUsable() || $grant->tenant_id !== $token->tenant_id) {
            throw PrivateApiRejected::because('grant_inactive');
        }

        $allowlist = $token->ip_allowlist ?? [];

        if ($allowlist !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowlist)) {
            throw PrivateApiRejected::because('ip_not_allowed');
        }

        $user = User::query()->find($grant->user_id);

        if ($user === null || $user->email_verified_at === null) {
            throw PrivateApiRejected::because('user_inactive');
        }

        $tenant = $this->tenants->find($grant->tenant_id);

        if ($tenant === null || ! in_array($tenant->summary->status, [TenantStatus::Active, TenantStatus::Trial], true)) {
            throw PrivateApiRejected::because('tenant_inactive');
        }

        $requested = array_values(array_intersect($token->scopes, $grant->scope_ceiling));
        $effective = $this->context->runAs($grant->tenant_id, function () use ($user, $requested): array {
            $this->eligibility->forgetPermissions();

            return $this->eligibility->effectiveScopes($user, $requested);
        });

        if ($effective === []) {
            throw PrivateApiRejected::because('no_effective_scope');
        }

        $this->touch($token, (string) $request->ip());

        return new PrivateApiPrincipal(
            grantId: $grant->id,
            tokenId: $token->id,
            keyId: $token->key_id,
            tenantId: $grant->tenant_id,
            userId: $user->id,
            clientKey: $token->client_key,
            scopes: $effective,
            dailyIssueLimit: $grant->daily_issue_limit,
            tokenExpiresAt: $token->expires_at,
            currency: $tenant->summary->currencyCode,
            mode: $grant->isLive() ? PrivateApiMode::Live : PrivateApiMode::Sandbox,
        );
    }

    private function touch(PrivateApiToken $token, string $ip): void
    {
        PrivateApiToken::query()
            ->whereKey($token->id)
            ->where(static fn ($query) => $query
                ->whereNull('last_used_at')
                ->orWhere('last_used_at', '<', CarbonImmutable::now()->subMinute()))
            ->update(['last_used_at' => CarbonImmutable::now(), 'last_used_ip' => substr($ip, 0, 45)]);
    }
}
