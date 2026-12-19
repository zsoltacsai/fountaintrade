<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Pos\Http\Requests\UpdatePosSettingsRequest;
use FountainTrade\Pos\Settings\PosSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class SettingsController
{
    public function __construct(
        private PosSettings $settings,
        private FeatureFlags $features,
        private TenantContext $tenantContext,
        private AuditLog $audit,
    ) {}

    public function edit(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('pos.settings.manage');

        $payload = $this->payload();

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('pos/Settings', $payload);
    }

    public function update(UpdatePosSettingsRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('pos.settings.manage');

        /** @var array{sale_sound_enabled?: bool, manual_line_requires_approval?: bool, use_receipt_name?: bool} $validated */
        $validated = $request->validated();
        $soundAvailable = $this->features->active('pos.sale-sound');
        $changed = [];

        if (array_key_exists('sale_sound_enabled', $validated) && $soundAvailable) {
            $this->record($changed, PosSettings::SALE_SOUND, (bool) $validated['sale_sound_enabled']);
        }

        if (array_key_exists('manual_line_requires_approval', $validated)) {
            $this->record($changed, PosSettings::MANUAL_LINE_REQUIRES_APPROVAL, (bool) $validated['manual_line_requires_approval']);
        }

        if (array_key_exists('use_receipt_name', $validated)) {
            $this->record($changed, PosSettings::USE_RECEIPT_NAME, (bool) $validated['use_receipt_name']);
        }

        $tenantId = (int) ($this->tenantContext->currentTenantId() ?? 0);
        $actor = $request->user();

        if ($changed !== [] && $tenantId > 0) {
            $this->audit->record(new AuditEntry(
                action: 'pos.settings.updated',
                tenantId: $tenantId,
                actorId: $actor instanceof User ? $actor->id : null,
                subjectType: 'pos_settings',
                subjectId: $tenantId,
                context: ['changed' => $changed],
                occurredAt: now()->toImmutable(),
            ));
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($this->payload());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('pos::pos.settings.saved')]);

        return redirect()->route('pos.settings.edit');
    }

    /**
     * @param  array<string, bool>  $changed
     */
    private function record(array &$changed, string $key, bool $value): void
    {
        if ($this->settings->set($key, $value)) {
            $changed[$key] = $value;
        }
    }

    /**
     * @return array{sale_sound_available: bool, sale_sound_enabled: bool, manual_line_requires_approval: bool, use_receipt_name: bool}
     */
    private function payload(): array
    {
        $all = $this->settings->all();

        return [
            'sale_sound_available' => $this->features->active('pos.sale-sound'),
            'sale_sound_enabled' => $all[PosSettings::SALE_SOUND],
            'manual_line_requires_approval' => $all[PosSettings::MANUAL_LINE_REQUIRES_APPROVAL],
            'use_receipt_name' => $all[PosSettings::USE_RECEIPT_NAME],
        ];
    }
}
