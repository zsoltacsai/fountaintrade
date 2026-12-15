<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Middleware;

use Closure;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantAccess;
use FountainTrade\Core\Contracts\Tenancy\TenantAccessMode;
use FountainTrade\Core\Tenancy\TenantSelector;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final readonly class EnsureTenantIsSelected
{
    public const string ALIAS = 'tenant';

    /**
     * @var list<string>
     */
    private const array READ_ONLY_ALLOWED_ROUTES = ['billing.*', 'core.tenants.*', 'core.notifications.*', 'core.tenant-lifecycle.*', 'core.privacy-requests.*', 'core.tenant-settings.dpa.accept', 'logout'];

    public function __construct(
        private TenantSelector $selector,
        private TenantAccess $access,
        private FeatureFlags $features,
    ) {}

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

        if ($this->isBlockedByReadOnlyMode($request)) {
            return $this->readOnly($request);
        }

        return $next($request);
    }

    private function isBlockedByReadOnlyMode(Request $request): bool
    {
        if ($request->isMethodSafe() || $request->routeIs(...self::READ_ONLY_ALLOWED_ROUTES)) {
            return false;
        }

        $tenant = $this->selector->current($request);

        return $tenant !== null
            && $this->access->mode($tenant->id) === TenantAccessMode::ReadOnly
            && $this->features->active(TenantAccess::ENFORCEMENT_FLAG, new FeatureContext($tenant->id));
    }

    private function readOnly(Request $request): Response
    {
        $message = __('core::tenancy.read_only');

        if ($request->expectsJson() && ! $request->inertia()) {
            return response()->json(['message' => $message, 'code' => 'billing_read_only'], Response::HTTP_FORBIDDEN);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return redirect()->back(fallback: route('dashboard'));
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
