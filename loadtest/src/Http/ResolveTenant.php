<?php

declare(strict_types=1);

namespace LoadTest\Http;

use App\Http\Middleware\LimitHeavyRequests;
use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class ResolveTenant
{
    public const string HEADER = 'X-Loadtest-Tenant';

    public const string ATTRIBUTE = 'loadtest_tenant_id';

    public function __construct(private ConnectionInterface $db) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $header = $request->header(self::HEADER);
        $tenantId = is_string($header) && ctype_digit($header) ? (int) $header : 0;

        if ($tenantId < 1 || ! $this->db->table('lt_tenants')->where('id', $tenantId)->exists()) {
            return new JsonResponse(['message' => 'Unknown tenant.'], Response::HTTP_NOT_FOUND);
        }

        $request->attributes->set(self::ATTRIBUTE, $tenantId);
        $request->attributes->set(LimitHeavyRequests::TENANT_ATTRIBUTE, $tenantId);

        return $next($request);
    }

    public static function tenantOf(Request $request): int
    {
        $tenantId = $request->attributes->get(self::ATTRIBUTE);

        return is_int($tenantId) ? $tenantId : 0;
    }
}
