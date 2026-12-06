<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi\Http\Middleware;

use Carbon\CarbonImmutable;
use Closure;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\ManagesTenantContext;
use FountainTrade\Invoicing\Models\PrivateApiCall;
use FountainTrade\Invoicing\PrivateApi\PrivateApiAuthenticator;
use FountainTrade\Invoicing\PrivateApi\PrivateApiPrincipal;
use FountainTrade\Invoicing\PrivateApi\PrivateApiRejected;
use FountainTrade\Invoicing\PrivateApi\PrivateApiResponder;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

final readonly class AuthenticatePrivateApi
{
    public function __construct(
        private FeatureFlags $features,
        private PrivateApiAuthenticator $authenticator,
        private ManagesTenantContext $context,
        private RateLimiter $limiter,
        private ConfigRepository $config,
        private LoggerInterface $logger,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->features->active((string) $this->config->get('invoicing.private_api.flag'), FeatureContext::platform())) {
            throw $this->notFound($request);
        }

        $principal = $this->authenticate($request);
        $requestId = (string) Str::ulid();
        $started = hrtime(true);
        $request->attributes->set(PrivateApiResponder::REQUEST_ID, $requestId);
        $request->attributes->set(PrivateApiResponder::PRINCIPAL, $principal);
        $this->context->set($principal->tenantId);

        try {
            $response = $this->throttled($request, $principal) ?? $next($request);
        } catch (Throwable $exception) {
            report($exception);
            $response = PrivateApiResponder::error($request, 500, 'server_error', 'The request could not be processed.');
        } finally {
            $this->context->clear();
        }

        $response->headers->set('X-Request-Id', $requestId);
        $response->headers->set('Cache-Control', 'no-store');
        $this->recordCall($request, $principal, $response, (int) ((hrtime(true) - $started) / 1_000_000));

        return $response;
    }

    private function authenticate(Request $request): PrivateApiPrincipal
    {
        $missKey = 'private-api-miss:'.$request->ip();
        $maxMisses = (int) $this->config->get('invoicing.private_api.limits.miss_per_minute', 30);

        if ($this->limiter->tooManyAttempts($missKey, $maxMisses)) {
            throw $this->notFound($request);
        }

        try {
            return $this->authenticator->authenticate($request);
        } catch (PrivateApiRejected $rejected) {
            $this->limiter->hit($missKey, 60);
            $this->logger->warning('invoicing.private_api.rejected', [
                'ip' => $request->ip(),
                'method' => $request->method(),
                'path' => $request->path(),
                'reason' => $rejected->getMessage(),
            ]);

            throw $this->notFound($request);
        }
    }

    private function throttled(Request $request, PrivateApiPrincipal $principal): ?Response
    {
        $checks = [['private-api', (int) $this->config->get('invoicing.private_api.limits.per_minute', 60)]];

        if ($request->isMethod('POST')) {
            $checks[] = ['private-api-write', (int) $this->config->get('invoicing.private_api.limits.write_per_minute', 20)];
        }

        foreach ($checks as [$name, $max]) {
            $key = $name.':'.$principal->keyId;

            if ($this->limiter->tooManyAttempts($key, $max)) {
                return PrivateApiResponder::error($request, 429, 'rate_limited', 'Too many requests.', headers: [
                    'Retry-After' => (string) max(1, $this->limiter->availableIn($key)),
                ]);
            }
        }

        foreach ($checks as [$name]) {
            $this->limiter->hit($name.':'.$principal->keyId, 60);
        }

        return null;
    }

    private function recordCall(Request $request, PrivateApiPrincipal $principal, Response $response, int $durationMs): void
    {
        try {
            $errorCode = $request->attributes->get(PrivateApiResponder::ERROR_CODE);
            $invoiceId = $request->attributes->get(PrivateApiResponder::INVOICE_ID);

            PrivateApiCall::query()->create([
                'tenant_id' => $principal->tenantId,
                'grant_id' => $principal->grantId,
                'token_id' => $principal->tokenId,
                'key_id' => $principal->keyId,
                'method' => $request->method(),
                'route' => mb_substr((string) ($request->route()?->getName() ?? 'unmatched'), 0, 64),
                'status' => $response->getStatusCode(),
                'error_code' => is_string($errorCode) ? $errorCode : null,
                'invoice_id' => is_int($invoiceId) ? $invoiceId : null,
                'ip' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 120),
                'request_id' => PrivateApiResponder::requestId($request),
                'duration_ms' => $durationMs,
                'replayed' => $request->attributes->get(PrivateApiResponder::REPLAYED) === true,
                'occurred_at' => CarbonImmutable::now(),
            ]);
        } catch (Throwable $exception) {
            $this->logger->error('invoicing.private_api.call_log_failed', ['error' => $exception::class]);
        }
    }

    private function notFound(Request $request): NotFoundHttpException
    {
        return new NotFoundHttpException(sprintf('The route %s could not be found.', $request->path()));
    }
}
