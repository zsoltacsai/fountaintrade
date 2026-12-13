<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http\Controllers;

use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Manufacturing\Settings\SettingsStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class OverviewController
{
    public function __construct(private SettingsStore $settings, private TenantPermissions $permissions, private FeatureFlags $features) {}

    public function show(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.view');

        $settings = $this->settings->current();
        $payload = [
            'mode' => $settings->mode->value,
            'mode_label' => $settings->mode->label(),
            'can_view_boms' => $request->user() !== null && $this->permissions->allows($request->user(), 'manufacturing.boms.view'),
            'can_view_orders' => $this->features->active('manufacturing.orders'),
            'can_view_shortages' => $request->user() !== null && $this->features->active('manufacturing.orders') && $this->features->active('manufacturing.purchase-suggestions') && $this->permissions->allows($request->user(), 'manufacturing.orders.view'),
            'can_view_reports' => $request->user() !== null && $this->features->active('manufacturing.orders') && $this->permissions->allows($request->user(), 'manufacturing.orders.view'),
            'can_manage_settings' => $request->user() !== null && $this->permissions->allows($request->user(), 'manufacturing.settings.manage'),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('manufacturing/Index', $payload);
    }
}
