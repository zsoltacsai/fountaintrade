<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\I18n\LocaleResolver;
use FountainTrade\Core\Models\Tenant;
use FountainTrade\Core\Tenancy\TenantSelector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class TenantSelectionController
{
    public function __construct(
        private TenantSelector $selector,
        private LocaleResolver $locales,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        $user = $this->user($request);
        $current = $this->selector->current($request);
        $tenants = $this->selector->selectableTenants($user);
        $lastUsed = $tenants->first(static fn (Tenant $tenant): bool => $tenant->getAttribute(TenantSelector::LAST_SELECTED_ATTRIBUTE) !== null);

        return Inertia::render('core/SelectTenant', [
            'tenants' => $tenants
                ->map(static fn (Tenant $tenant): array => [
                    'id' => $tenant->id,
                    'name' => $tenant->name,
                    'current' => $current !== null && $current->id === $tenant->id,
                    'last_used' => $lastUsed !== null && $lastUsed->id === $tenant->id,
                ])
                ->values()
                ->all(),
        ]);
    }

    public function store(Request $request, int $tenant): RedirectResponse|JsonResponse
    {
        $user = $this->user($request);
        $target = $this->selector->selectableTenant($user, $tenant);

        abort_unless($target instanceof Tenant, 404);

        $this->selector->select($request, $user, $target);

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['tenant' => ['id' => $target->id, 'name' => $target->name]]);
        }

        $locale = $this->locales->resolve($request);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('core::tenancy.switched', ['name' => $target->name], $locale)]);

        return redirect()->intended(route('dashboard'));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
