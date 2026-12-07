<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Tenancy\TenantDirectory;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiAccess;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiCallData;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiException;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiGrantData;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiIssuedToken;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiMembershipOption;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiMode;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiScope;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiTokenData;
use FountainTrade\Invoicing\Models\PrivateApiCall;
use FountainTrade\Invoicing\Models\PrivateApiGrant;
use FountainTrade\Invoicing\Models\PrivateApiToken;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Database\ConnectionInterface;
use Symfony\Component\HttpFoundation\IpUtils;

final readonly class EloquentPrivateApiAccess implements PrivateApiAccess
{
    private const string CLIENT_KEY_PATTERN = '/^[a-z0-9][a-z0-9._-]{1,63}$/';

    public function __construct(
        private ConnectionInterface $database,
        private ConfigRepository $config,
        private TenantDirectory $tenants,
        private GrantEligibility $eligibility,
        private TokenCodec $codec,
        private PrivateApiAudit $audit,
    ) {}

    public function grants(int $limit = 200): array
    {
        $grants = PrivateApiGrant::query()->orderByDesc('id')->limit($limit)->get();
        $tokens = PrivateApiToken::query()
            ->whereIn('grant_id', $grants->pluck('id'))
            ->orderBy('id')
            ->get()
            ->groupBy('grant_id');

        return array_values($grants
            ->map(fn (PrivateApiGrant $grant): PrivateApiGrantData => $this->grantData($grant, array_values($tokens->get($grant->id)?->all() ?? [])))
            ->all());
    }

    public function grant(int $grantId): ?PrivateApiGrantData
    {
        $grant = PrivateApiGrant::query()->find($grantId);

        if ($grant === null) {
            return null;
        }

        return $this->grantData($grant, array_values($grant->tokens()->get()->all()));
    }

    public function candidates(string $email): array
    {
        $user = User::query()->where('email', mb_strtolower(trim($email)))->first();

        if ($user === null) {
            return [];
        }

        $options = [];

        foreach ($user->tenants()->get() as $tenant) {
            $tenantId = (int) $tenant->getKey();
            $options[] = new PrivateApiMembershipOption(
                userId: $user->id,
                userName: $user->name,
                userEmail: $user->email,
                tenantId: $tenantId,
                tenantName: (string) $tenant->getAttribute('name'),
                problems: $this->eligibility->problems($user, $tenantId, PrivateApiScope::defaults()),
            );
        }

        return $options;
    }

    public function createGrant(
        int $administratorId,
        int $userId,
        int $tenantId,
        array $scopeCeiling,
        CarbonImmutable $expiresAt,
        string $reason,
        int $dailyIssueLimit,
        PrivateApiMode $mode = PrivateApiMode::Sandbox,
    ): PrivateApiGrantData {
        $user = User::query()->find($userId) ?? throw PrivateApiException::userNotFound();
        $scopeCeiling = $this->validScopes($scopeCeiling);
        $this->assertExpiry($expiresAt, (int) $this->config->get('invoicing.private_api.max_grant_days', 365));

        $problems = $this->eligibility->problems($user, $tenantId, $scopeCeiling);

        if ($problems !== []) {
            throw PrivateApiException::notEligible($problems);
        }

        $dailyIssueLimit = max(1, min($dailyIssueLimit, 10000));

        $grant = $this->database->transaction(function () use ($administratorId, $userId, $tenantId, $scopeCeiling, $expiresAt, $reason, $dailyIssueLimit, $mode): PrivateApiGrant {
            $existing = PrivateApiGrant::query()
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if ($existing !== null && $existing->isUsable()) {
                throw PrivateApiException::grantExists();
            }

            $attributes = [
                'status' => PrivateApiGrant::ACTIVE,
                'mode' => $mode->value,
                'scope_ceiling' => $scopeCeiling,
                'daily_issue_limit' => $dailyIssueLimit,
                'expires_at' => $expiresAt,
                'reason' => mb_substr(trim($reason), 0, 500),
                'granted_by' => $administratorId,
                'revoked_at' => null,
                'revoked_by' => null,
                'revoke_reason' => null,
            ];

            if ($existing === null) {
                return PrivateApiGrant::query()->create(['tenant_id' => $tenantId, 'user_id' => $userId, ...$attributes]);
            }

            $this->revokeTokensOf($existing->id, $administratorId);
            $existing->fill($attributes)->save();

            return $existing;
        });

        $this->audit->record('grant.created', $administratorId, 'invoicing_api_grant', $grant->id, $tenantId, [
            'user_id' => $userId,
            'mode' => $mode->value,
            'scopes' => $scopeCeiling,
            'expires_at' => $expiresAt->toIso8601String(),
            'daily_issue_limit' => $dailyIssueLimit,
            'reason' => $grant->reason,
        ]);

        return $this->grantData($grant, []);
    }

    public function revokeAllGrants(?int $administratorId, string $reason): int
    {
        $revoked = 0;

        foreach (PrivateApiGrant::query()->where('status', PrivateApiGrant::ACTIVE)->pluck('id') as $grantId) {
            try {
                $this->revokeGrant((int) $grantId, $administratorId, $reason);
                $revoked++;
            } catch (PrivateApiException) {
                continue;
            }
        }

        return $revoked;
    }

    public function revokeGrant(int $grantId, ?int $administratorId, string $reason): void
    {
        $revokedTokens = 0;

        $grant = $this->database->transaction(function () use ($grantId, $administratorId, $reason, &$revokedTokens): PrivateApiGrant {
            $grant = PrivateApiGrant::query()->lockForUpdate()->find($grantId) ?? throw PrivateApiException::grantNotFound();

            if ($grant->status === PrivateApiGrant::REVOKED) {
                throw PrivateApiException::grantInactive();
            }

            $grant->forceFill([
                'status' => PrivateApiGrant::REVOKED,
                'revoked_at' => CarbonImmutable::now(),
                'revoked_by' => $administratorId,
                'revoke_reason' => mb_substr(trim($reason), 0, 500),
            ])->save();

            $revokedTokens = $this->revokeTokensOf($grant->id, $administratorId);

            return $grant;
        });

        $this->audit->record('grant.revoked', $administratorId, 'invoicing_api_grant', $grant->id, $grant->tenant_id, [
            'user_id' => $grant->user_id,
            'reason' => $grant->revoke_reason,
            'revoked_keys' => $revokedTokens,
        ]);
    }

    public function createToken(
        int $grantId,
        int $administratorId,
        string $name,
        string $clientKey,
        array $scopes,
        array $ipAllowlist,
        CarbonImmutable $expiresAt,
    ): PrivateApiIssuedToken {
        $name = trim($name);

        if ($name === '' || mb_strlen($name) > 120) {
            throw PrivateApiException::invalidName();
        }

        if (preg_match(self::CLIENT_KEY_PATTERN, $clientKey) !== 1) {
            throw PrivateApiException::invalidClientKey();
        }

        $scopes = $this->validScopes($scopes);
        $ipAllowlist = $this->validAllowlist($ipAllowlist);

        $issued = $this->database->transaction(function () use ($grantId, $administratorId, $name, $clientKey, $scopes, $ipAllowlist, $expiresAt): PrivateApiIssuedToken {
            $grant = PrivateApiGrant::query()->lockForUpdate()->find($grantId) ?? throw PrivateApiException::grantNotFound();

            if (! $grant->isUsable()) {
                throw PrivateApiException::grantInactive();
            }

            if (array_diff($scopes, $grant->scope_ceiling) !== []) {
                throw PrivateApiException::invalidScopes();
            }

            $this->assertExpiry($expiresAt, (int) $this->config->get('invoicing.private_api.max_token_days', 365));

            if ($expiresAt > $grant->expires_at) {
                throw PrivateApiException::invalidExpiry();
            }

            return $this->mint($grant, $administratorId, $name, $clientKey, $scopes, $ipAllowlist, $expiresAt, null);
        });

        $this->audit->record('token.created', $administratorId, 'invoicing_api_token', $issued->token->id, $this->tenantOfGrant($grantId), [
            'key_id' => $issued->token->keyId,
            'grant_id' => $grantId,
            'client_key' => $clientKey,
            'scopes' => $scopes,
            'ip_restricted' => $ipAllowlist !== [],
            'expires_at' => $expiresAt->toIso8601String(),
        ]);

        return $issued;
    }

    public function rotateToken(int $tokenId, int $administratorId): PrivateApiIssuedToken
    {
        $overlap = (int) $this->config->get('invoicing.private_api.rotation_overlap_days', 7);
        $defaultDays = (int) $this->config->get('invoicing.private_api.default_token_days', 90);

        $issued = $this->database->transaction(function () use ($tokenId, $administratorId, $overlap, $defaultDays): PrivateApiIssuedToken {
            $old = PrivateApiToken::query()->lockForUpdate()->find($tokenId) ?? throw PrivateApiException::tokenNotFound();
            $grant = PrivateApiGrant::query()->lockForUpdate()->findOrFail($old->grant_id);

            if (! $old->isUsable() || ! $grant->isUsable()) {
                throw PrivateApiException::tokenInactive();
            }

            $now = CarbonImmutable::now();
            $expiresAt = $now->addDays($defaultDays);
            $expiresAt = $expiresAt > $grant->expires_at ? $grant->expires_at : $expiresAt;
            $scopes = array_values(array_intersect($old->scopes, $grant->scope_ceiling));

            $issued = $this->mint($grant, $administratorId, $old->name, $old->client_key, $scopes, $old->ip_allowlist ?? [], $expiresAt, $old->id);

            $shortened = $now->addDays($overlap);

            if ($old->expires_at > $shortened) {
                $old->forceFill(['expires_at' => $shortened])->save();
            }

            return $issued;
        });

        $this->audit->record('token.rotated', $administratorId, 'invoicing_api_token', $issued->token->id, $this->tenantOfGrant($issued->token->grantId), [
            'key_id' => $issued->token->keyId,
            'grant_id' => $issued->token->grantId,
            'replaces_id' => $tokenId,
        ]);

        return $issued;
    }

    public function revokeToken(int $tokenId, int $administratorId, string $reason): void
    {
        $token = $this->database->transaction(function () use ($tokenId, $administratorId): PrivateApiToken {
            $token = PrivateApiToken::query()->lockForUpdate()->find($tokenId) ?? throw PrivateApiException::tokenNotFound();

            if ($token->revoked_at !== null) {
                throw PrivateApiException::tokenInactive();
            }

            $token->forceFill(['revoked_at' => CarbonImmutable::now(), 'revoked_by' => $administratorId])->save();

            return $token;
        });

        $this->audit->record('token.revoked', $administratorId, 'invoicing_api_token', $token->id, $token->tenant_id, [
            'key_id' => $token->key_id,
            'grant_id' => $token->grant_id,
            'reason' => mb_substr(trim($reason), 0, 500),
        ]);
    }

    public function calls(?int $grantId = null, int $limit = 100): array
    {
        $query = PrivateApiCall::query()->orderByDesc('id')->limit(max(1, min($limit, 500)));

        if ($grantId !== null) {
            $query->where('grant_id', $grantId);
        }

        return array_values($query->get()
            ->map(static fn (PrivateApiCall $call): PrivateApiCallData => new PrivateApiCallData(
                id: $call->id,
                tenantId: $call->tenant_id,
                grantId: $call->grant_id,
                keyId: $call->key_id,
                method: $call->method,
                route: $call->route,
                status: $call->status,
                errorCode: $call->error_code,
                invoiceId: $call->invoice_id,
                ip: $call->ip,
                requestId: $call->request_id,
                durationMs: $call->duration_ms,
                replayed: $call->replayed,
                occurredAt: $call->occurred_at,
            ))
            ->all());
    }

    /**
     * @param  list<string>  $scopes
     * @param  list<string>  $ipAllowlist
     */
    private function mint(
        PrivateApiGrant $grant,
        int $administratorId,
        string $name,
        string $clientKey,
        array $scopes,
        array $ipAllowlist,
        CarbonImmutable $expiresAt,
        ?int $rotatedFrom,
    ): PrivateApiIssuedToken {
        $active = PrivateApiToken::query()
            ->where('grant_id', $grant->id)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', CarbonImmutable::now())
            ->count();

        if ($active >= (int) $this->config->get('invoicing.private_api.max_active_tokens', 3)) {
            throw PrivateApiException::tokenLimitReached();
        }

        $generated = $this->codec->generate();

        $token = PrivateApiToken::query()->create([
            'grant_id' => $grant->id,
            'tenant_id' => $grant->tenant_id,
            'key_id' => $generated['keyId'],
            'secret_hash' => $generated['hash'],
            'name' => $name,
            'client_key' => $clientKey,
            'scopes' => $scopes,
            'ip_allowlist' => $ipAllowlist === [] ? null : $ipAllowlist,
            'expires_at' => $expiresAt,
            'rotated_from_id' => $rotatedFrom,
            'created_by' => $administratorId,
        ]);

        return new PrivateApiIssuedToken($this->tokenData($token), $generated['raw']);
    }

    private function revokeTokensOf(int $grantId, ?int $administratorId): int
    {
        return PrivateApiToken::query()
            ->where('grant_id', $grantId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => CarbonImmutable::now(), 'revoked_by' => $administratorId]);
    }

    private function tenantOfGrant(int $grantId): int
    {
        return (int) PrivateApiGrant::query()->whereKey($grantId)->value('tenant_id');
    }

    /**
     * @param  list<string>  $scopes
     * @return list<string>
     */
    private function validScopes(array $scopes): array
    {
        $scopes = array_values(array_unique($scopes));

        if ($scopes === [] || array_diff($scopes, PrivateApiScope::values()) !== []) {
            throw PrivateApiException::invalidScopes();
        }

        return $scopes;
    }

    /**
     * @param  list<string>  $entries
     * @return list<string>
     */
    private function validAllowlist(array $entries): array
    {
        $clean = [];

        foreach ($entries as $entry) {
            $entry = trim($entry);

            if ($entry === '') {
                continue;
            }

            [$address, $mask] = array_pad(explode('/', $entry, 2), 2, null);
            $version = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ? 4 : (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? 6 : 0);

            if ($version === 0 || ($mask !== null && (! ctype_digit($mask) || (int) $mask > ($version === 4 ? 32 : 128)))) {
                throw PrivateApiException::invalidAllowlist();
            }

            if (! IpUtils::checkIp($address, $entry)) {
                throw PrivateApiException::invalidAllowlist();
            }

            $clean[] = $entry;
        }

        return array_values(array_unique($clean));
    }

    private function assertExpiry(CarbonImmutable $expiresAt, int $maxDays): void
    {
        $now = CarbonImmutable::now();

        if ($expiresAt <= $now || $expiresAt > $now->addDays($maxDays)->addMinute()) {
            throw PrivateApiException::invalidExpiry();
        }
    }

    /**
     * @param  list<PrivateApiToken>  $tokens
     */
    private function grantData(PrivateApiGrant $grant, array $tokens): PrivateApiGrantData
    {
        $user = User::query()->findOrFail($grant->user_id);
        $tenant = $this->tenants->find($grant->tenant_id);
        $tokenData = array_map(fn (PrivateApiToken $token): PrivateApiTokenData => $this->tokenData($token), $tokens);
        $lastUsed = null;

        foreach ($tokens as $token) {
            if ($token->last_used_at !== null && ($lastUsed === null || $token->last_used_at > $lastUsed)) {
                $lastUsed = $token->last_used_at;
            }
        }

        return new PrivateApiGrantData(
            id: $grant->id,
            tenantId: $grant->tenant_id,
            tenantName: $tenant?->summary->name ?? '',
            userId: $grant->user_id,
            userName: $user->name,
            userEmail: $user->email,
            status: $this->grantStatus($grant),
            scopeCeiling: $grant->scope_ceiling,
            dailyIssueLimit: $grant->daily_issue_limit,
            expiresAt: $grant->expires_at,
            reason: $grant->reason,
            revokedAt: $grant->revoked_at,
            revokeReason: $grant->revoke_reason,
            activeTokens: count(array_filter($tokenData, static fn (PrivateApiTokenData $token): bool => $token->status === 'active')),
            lastUsedAt: $lastUsed,
            tokens: $tokenData,
            createdAt: $grant->created_at,
            mode: PrivateApiMode::tryFrom($grant->mode) ?? PrivateApiMode::Sandbox,
        );
    }

    private function grantStatus(PrivateApiGrant $grant): string
    {
        if ($grant->status === PrivateApiGrant::REVOKED) {
            return 'revoked';
        }

        return $grant->expires_at->isPast() ? 'expired' : 'active';
    }

    private function tokenData(PrivateApiToken $token): PrivateApiTokenData
    {
        $status = match (true) {
            $token->revoked_at !== null => 'revoked',
            $token->expires_at->isPast() => 'expired',
            default => 'active',
        };

        return new PrivateApiTokenData(
            id: $token->id,
            grantId: $token->grant_id,
            keyId: $token->key_id,
            name: $token->name,
            clientKey: $token->client_key,
            scopes: $token->scopes,
            ipAllowlist: $token->ip_allowlist ?? [],
            expiresAt: $token->expires_at,
            lastUsedAt: $token->last_used_at,
            lastUsedIp: $token->last_used_ip,
            revokedAt: $token->revoked_at,
            status: $status,
            createdAt: $token->created_at,
        );
    }
}
