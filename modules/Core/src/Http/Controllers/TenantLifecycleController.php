<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycle;
use FountainTrade\Core\Contracts\Privacy\TenantLifecycleRequestData;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Http\Concerns\ChoosesResponseFormat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

final readonly class TenantLifecycleController
{
    use ChoosesResponseFormat;

    public function __construct(
        private TenantLifecycle $lifecycle,
        private TenantPermissions $permissions,
        private TenantContext $tenant,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('core.privacy.manage');

        $requests = array_map(self::serialize(...), $this->lifecycle->forTenant($this->tenantId()));
        $pending = $this->lifecycle->pendingDeletion($this->tenantId());
        $data = [
            'requests' => $requests,
            'pendingDeletion' => $pending === null ? null : self::serialize($pending),
            'graceDays' => max(0, (int) config('core_retention.tenant_delete_grace_days', 30)),
            'exportDays' => max(1, (int) config('core_retention.tenant_export_days', 7)),
            'isOwner' => $this->isOwner($request),
        ];

        if ($this->wantsJson($request)) {
            return response()->json($data);
        }

        return Inertia::render('core/TenantLifecycle', $data);
    }

    public function requestExport(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('core.privacy.manage');

        $created = $this->lifecycle->requestExport($this->tenantId(), $this->userId($request));

        if ($this->wantsJson($request)) {
            return response()->json(['request' => self::serialize($created)], 202);
        }

        $this->toast('success', __('core::privacy.lifecycle.export_requested'));

        return to_route('core.tenant-lifecycle.index');
    }

    public function download(Request $request, int $lifecycleRequest): SymfonyResponse
    {
        Gate::authorize('core.privacy.manage');

        $contents = $this->lifecycle->exportContents($this->tenantId(), $lifecycleRequest) ?? abort(404);

        return new Response($contents, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="workspace-export-'.$lifecycleRequest.'.json"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function requestDeletion(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('core.privacy.manage');
        $this->assertOwner($request);

        $request->validate(['password' => ['required', 'string', 'current_password']]);

        $created = $this->lifecycle->requestDeletion($this->tenantId(), $this->userId($request));

        if ($this->wantsJson($request)) {
            return response()->json(['request' => self::serialize($created)], 202);
        }

        $this->toast('success', __('core::privacy.lifecycle.deletion_requested'));

        return to_route('core.tenant-lifecycle.index');
    }

    public function cancelDeletion(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('core.privacy.manage');
        $this->assertOwner($request);

        $cancelled = $this->lifecycle->cancelDeletion($this->tenantId(), $this->userId($request));

        if ($this->wantsJson($request)) {
            return response()->json(['cancelled' => $cancelled]);
        }

        $this->toast('success', __('core::privacy.lifecycle.deletion_cancelled'));

        return to_route('core.tenant-lifecycle.index');
    }

    private function assertOwner(Request $request): void
    {
        if (! $this->isOwner($request)) {
            abort(403);
        }
    }

    private function isOwner(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && $this->permissions->hasRole($user, SystemRole::Owner);
    }

    private function tenantId(): int
    {
        return (int) $this->tenant->currentTenantId();
    }

    private function userId(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }

    /**
     * @return array<string, mixed>
     */
    private static function serialize(TenantLifecycleRequestData $data): array
    {
        return [
            'id' => $data->id,
            'type' => $data->type->value,
            'status' => $data->status->value,
            'requested_at' => $data->requestedAt->toIso8601String(),
            'scheduled_for' => $data->scheduledFor?->toIso8601String(),
            'expires_at' => $data->expiresAt?->toIso8601String(),
            'completed_at' => $data->completedAt?->toIso8601String(),
        ];
    }
}
