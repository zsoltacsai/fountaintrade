<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\ConfirmIntegrationActionRequest;
use App\Http\Requests\Admin\RotateIntegrationTokenRequest;
use App\Http\Requests\Admin\StoreIntegrationGrantRequest;
use App\Http\Requests\Admin\StoreIntegrationTokenRequest;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiAccess;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiCallData;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiException;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiGrantData;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiIssuedToken;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiMembershipOption;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiMode;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiScope;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiTokenData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class IntegrationAccessController
{
    private const array ERRORS = [
        'user_not_found' => 'admin.integrations.error.user_not_found',
        'not_eligible' => 'admin.integrations.error.not_eligible',
        'grant_exists' => 'admin.integrations.error.grant_exists',
        'grant_not_found' => 'admin.integrations.error.grant_not_found',
        'grant_inactive' => 'admin.integrations.error.grant_inactive',
        'token_not_found' => 'admin.integrations.error.token_not_found',
        'token_inactive' => 'admin.integrations.error.token_inactive',
        'token_limit_reached' => 'admin.integrations.error.token_limit_reached',
        'invalid_scopes' => 'admin.integrations.error.invalid_scopes',
        'invalid_expiry' => 'admin.integrations.error.invalid_expiry',
        'invalid_allowlist' => 'admin.integrations.error.invalid_allowlist',
        'invalid_client_key' => 'admin.integrations.error.invalid_client_key',
        'invalid_name' => 'admin.integrations.error.invalid_name',
    ];

    public function __construct(
        private PrivateApiAccess $access,
        private FeatureFlags $features,
    ) {}

    public function index(Request $request): Response
    {
        $email = trim((string) $request->query('email', ''));

        return Inertia::render('admin/integrations/Index', [
            'grants' => array_map(self::grantSummary(...), $this->access->grants()),
            'candidates' => $email === '' ? [] : array_map(self::candidate(...), $this->access->candidates($email)),
            'filters' => ['email' => $email],
            'scopes' => PrivateApiScope::values(),
            'defaults' => [
                'mode' => PrivateApiMode::Sandbox->value,
                'scopes' => PrivateApiScope::defaults(),
                'expires_in_days' => (int) config('invoicing.private_api.max_grant_days', 365) >= 90 ? 90 : (int) config('invoicing.private_api.max_grant_days', 365),
                'daily_issue_limit' => (int) config('invoicing.private_api.daily_issue_limit', 200),
                'max_expires_in_days' => (int) config('invoicing.private_api.max_grant_days', 365),
            ],
            'api_enabled' => $this->apiEnabled(),
        ]);
    }

    public function store(StoreIntegrationGrantRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            $grant = $this->access->createGrant(
                administratorId: (int) $request->user()->getAuthIdentifier(),
                userId: (int) $data['user_id'],
                tenantId: (int) $data['tenant_id'],
                scopeCeiling: array_values($data['scopes']),
                expiresAt: CarbonImmutable::now()->addDays((int) $data['expires_in_days']),
                reason: (string) $data['reason'],
                dailyIssueLimit: (int) $data['daily_issue_limit'],
                mode: PrivateApiMode::tryFrom((string) ($data['mode'] ?? '')) ?? PrivateApiMode::Sandbox,
            );
        } catch (PrivateApiException $exception) {
            throw self::invalid($exception, 'user_id');
        }

        return to_route('admin.integrations.show', ['grant' => $grant->id]);
    }

    public function show(string $grant): Response
    {
        $data = $this->access->grant((int) $grant) ?? throw new NotFoundHttpException;

        return Inertia::render('admin/integrations/Show', [
            'grant' => [
                ...self::grantSummary($data),
                'reason' => $data->reason,
                'revoke_reason' => $data->revokeReason,
                'tokens' => array_map(self::token(...), $data->tokens),
            ],
            'calls' => array_map(self::call(...), $this->access->calls($data->id)),
            'scopes' => PrivateApiScope::values(),
            'defaults' => [
                'expires_in_days' => (int) config('invoicing.private_api.default_token_days', 90),
                'max_expires_in_days' => (int) config('invoicing.private_api.max_token_days', 365),
                'max_active_tokens' => (int) config('invoicing.private_api.max_active_tokens', 3),
            ],
            'base_path' => '/'.trim((string) config('invoicing.private_api.prefix'), '/'),
            'api_enabled' => $this->apiEnabled(),
        ]);
    }

    public function revoke(ConfirmIntegrationActionRequest $request, string $grant): RedirectResponse
    {
        try {
            $this->access->revokeGrant((int) $grant, (int) $request->user()->getAuthIdentifier(), (string) $request->validated('reason'));
        } catch (PrivateApiException $exception) {
            throw self::invalid($exception, 'reason');
        }

        return to_route('admin.integrations.show', ['grant' => (int) $grant]);
    }

    public function storeToken(StoreIntegrationTokenRequest $request, string $grant): JsonResponse
    {
        $data = $request->validated();
        $allowlist = array_values(array_filter(
            array_map('trim', preg_split('/[\s,]+/', (string) ($data['ip_allowlist'] ?? '')) ?: []),
            static fn (string $entry): bool => $entry !== '',
        ));

        $grantData = $this->access->grant((int) $grant) ?? throw new NotFoundHttpException;
        $requestedExpiry = CarbonImmutable::now()->addDays((int) $data['expires_in_days']);

        try {
            $issued = $this->access->createToken(
                grantId: (int) $grant,
                administratorId: (int) $request->user()->getAuthIdentifier(),
                name: (string) $data['name'],
                clientKey: (string) $data['client_key'],
                scopes: array_values($data['scopes']),
                ipAllowlist: $allowlist,
                expiresAt: $requestedExpiry->greaterThan($grantData->expiresAt) ? $grantData->expiresAt : $requestedExpiry,
            );
        } catch (PrivateApiException $exception) {
            throw self::invalid($exception, 'name');
        }

        return self::revealed($issued);
    }

    public function rotateToken(RotateIntegrationTokenRequest $request, string $token): JsonResponse
    {
        try {
            $issued = $this->access->rotateToken((int) $token, (int) $request->user()->getAuthIdentifier());
        } catch (PrivateApiException $exception) {
            throw self::invalid($exception, 'password');
        }

        return self::revealed($issued);
    }

    public function revokeToken(ConfirmIntegrationActionRequest $request, string $token): RedirectResponse
    {
        try {
            $this->access->revokeToken((int) $token, (int) $request->user()->getAuthIdentifier(), (string) $request->validated('reason'));
        } catch (PrivateApiException $exception) {
            throw self::invalid($exception, 'reason');
        }

        return back();
    }

    private function apiEnabled(): bool
    {
        return $this->features->active((string) config('invoicing.private_api.flag'), FeatureContext::platform());
    }

    private static function revealed(PrivateApiIssuedToken $issued): JsonResponse
    {
        return response()
            ->json(['token' => $issued->reveal(), 'key_id' => $issued->token->keyId, 'expires_at' => $issued->token->expiresAt->toIso8601String()], 201)
            ->header('Cache-Control', 'no-store, private');
    }

    private static function invalid(PrivateApiException $exception, string $field): ValidationException
    {
        $key = self::ERRORS[$exception->reason] ?? self::ERRORS['not_eligible'];
        $message = __($key);

        if ($exception->problems !== []) {
            $message .= ' '.implode(', ', $exception->problems);
        }

        return ValidationException::withMessages([$field => $message]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function grantSummary(PrivateApiGrantData $grant): array
    {
        return [
            'id' => $grant->id,
            'tenant_id' => $grant->tenantId,
            'tenant_name' => $grant->tenantName,
            'user_name' => $grant->userName,
            'user_email' => $grant->userEmail,
            'status' => $grant->status,
            'mode' => $grant->mode->value,
            'scope_ceiling' => $grant->scopeCeiling,
            'daily_issue_limit' => $grant->dailyIssueLimit,
            'expires_at' => $grant->expiresAt->toIso8601String(),
            'revoked_at' => $grant->revokedAt?->toIso8601String(),
            'active_tokens' => $grant->activeTokens,
            'last_used_at' => $grant->lastUsedAt?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function token(PrivateApiTokenData $token): array
    {
        return [
            'id' => $token->id,
            'key_id' => $token->keyId,
            'name' => $token->name,
            'client_key' => $token->clientKey,
            'scopes' => $token->scopes,
            'ip_allowlist' => $token->ipAllowlist,
            'expires_at' => $token->expiresAt->toIso8601String(),
            'last_used_at' => $token->lastUsedAt?->toIso8601String(),
            'last_used_ip' => $token->lastUsedIp,
            'revoked_at' => $token->revokedAt?->toIso8601String(),
            'status' => $token->status,
            'created_at' => $token->createdAt->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function candidate(PrivateApiMembershipOption $option): array
    {
        return [
            'user_id' => $option->userId,
            'user_name' => $option->userName,
            'user_email' => $option->userEmail,
            'tenant_id' => $option->tenantId,
            'tenant_name' => $option->tenantName,
            'problems' => $option->problems,
            'eligible' => $option->eligible(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function call(PrivateApiCallData $call): array
    {
        return [
            'id' => $call->id,
            'key_id' => $call->keyId,
            'method' => $call->method,
            'route' => $call->route,
            'status' => $call->status,
            'error_code' => $call->errorCode,
            'invoice_id' => $call->invoiceId,
            'ip' => $call->ip,
            'request_id' => $call->requestId,
            'duration_ms' => $call->durationMs,
            'replayed' => $call->replayed,
            'occurred_at' => $call->occurredAt->toIso8601String(),
        ];
    }
}
