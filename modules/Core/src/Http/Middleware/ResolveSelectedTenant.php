<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Middleware;

use Closure;
use FountainTrade\Core\Tenancy\TenantSelector;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class ResolveSelectedTenant
{
    public function __construct(private TenantSelector $selector) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->selector->resolve($request);

        return $next($request);
    }
}
