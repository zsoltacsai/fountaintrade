<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Http\Middleware;

use Closure;
use FountainTrade\Invoicing\Contracts\LegacyProviderPolicy;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final readonly class EnsureProviderIsVisible
{
    public const string ALIAS = 'invoicing.provider-visible';

    public function __construct(private LegacyProviderPolicy $policy) {}

    public function handle(Request $request, Closure $next, string $providerCode): Response
    {
        abort_unless($this->policy->selectable($providerCode), 404);

        return $next($request);
    }
}
