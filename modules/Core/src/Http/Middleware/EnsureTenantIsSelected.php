<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Middleware;

use Closure;
use FountainTrade\Core\Tenancy\TenantSelector;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final readonly class EnsureTenantIsSelected
{
    public const string ALIAS = 'tenant';

    public function __construct(private TenantSelector $selector) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->selector->current($request) === null) {
            return $this->selectionRequired($request);
        }

        if ($this->isStale($request)) {
            return $this->staleSelection($request);
        }

        return $next($request);
    }

    private function isStale(Request $request): bool
    {
        if ($request->isMethodSafe() && ! $request->headers->has('X-Inertia-Partial-Component')) {
            return false;
        }

        $sent = $request->headers->get(TenantSelector::HEADER);

        if ($sent === null) {
            return $request->inertia();
        }

        $expected = $this->selector->selectionKey($request);

        return $expected === null || ! hash_equals($expected, $sent);
    }

    private function selectionRequired(Request $request): Response
    {
        $message = __($this->selector->selectionWasLost($request) ? 'core::tenancy.selection_lost' : 'core::tenancy.selection_required');

        if ($request->expectsJson() && ! $request->inertia()) {
            return response()->json(['message' => $message], Response::HTTP_CONFLICT);
        }

        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        if ($this->selector->selectionWasLost($request)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $message]);
        }

        return redirect()->route('core.tenants.index');
    }

    private function staleSelection(Request $request): Response
    {
        $message = __('core::tenancy.switched_elsewhere');

        if ($request->expectsJson() && ! $request->inertia()) {
            return response()->json(['message' => $message], Response::HTTP_CONFLICT);
        }

        if ($request->isMethod('GET')) {
            return Inertia::location($request->fullUrl());
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return Inertia::location($this->sameOriginReferer($request) ?? route('dashboard'));
    }

    private function sameOriginReferer(Request $request): ?string
    {
        $referer = $request->headers->get('referer');

        $origin = $request->getSchemeAndHttpHost();

        if (! is_string($referer) || ($referer !== $origin && ! str_starts_with($referer, $origin.'/'))) {
            return null;
        }

        return $referer;
    }
}
