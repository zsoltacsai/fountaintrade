<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\PrivateApi\Http\Middleware;

use Closure;
use FountainTrade\Invoicing\Contracts\PrivateApi\PrivateApiScope;
use FountainTrade\Invoicing\PrivateApi\PrivateApiPrincipal;
use FountainTrade\Invoicing\PrivateApi\PrivateApiResponder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class RequirePrivateApiScope
{
    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $principal = $request->attributes->get(PrivateApiResponder::PRINCIPAL);
        $required = PrivateApiScope::tryFrom($scope);

        if (! $principal instanceof PrivateApiPrincipal || $required === null || ! $principal->can($required)) {
            return PrivateApiResponder::error($request, 403, 'insufficient_scope', 'The token has no scope for this operation.');
        }

        return $next($request);
    }
}
