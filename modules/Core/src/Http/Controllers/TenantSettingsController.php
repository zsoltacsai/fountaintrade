<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\Audit\AuditEntry;
use FountainTrade\Core\Contracts\Audit\AuditLog;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Http\Requests\UpdateTenantSettingsRequest;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final readonly class TenantSettingsController
{
    public function __construct(
        private TenantContext $tenantContext,
        private AuditLog $audit,
    ) {}

    public function show(): JsonResponse
    {
        Gate::authorize('core.settings.view');

        return response()->json(['tenant' => self::serialize($this->tenant())]);
    }

    public function update(UpdateTenantSettingsRequest $request): JsonResponse
    {
        Gate::authorize('core.settings.manage');

        /** @var array{name: string, locale?: string|null} $validated */
        $validated = $request->validated();

        $tenant = $this->tenant();
        $settings = $tenant->settings ?? [];
        $previousName = $tenant->name;
        $previousLocale = $settings['locale'] ?? null;

        if (($validated['locale'] ?? null) === null) {
            unset($settings['locale']);
        } else {
            $settings['locale'] = $validated['locale'];
        }

        $tenant->forceFill(['name' => $validated['name'], 'settings' => $settings])->save();

        $actor = $request->user();

        $this->audit->record(new AuditEntry(
            action: 'tenant.settings.updated',
            tenantId: $tenant->id,
            actorId: $actor instanceof User ? $actor->id : null,
            subjectType: 'tenant',
            subjectId: $tenant->id,
            context: [
                'previous_name' => $previousName,
                'name' => $tenant->name,
                'previous_locale' => $previousLocale,
                'locale' => $settings['locale'] ?? null,
            ],
        ));

        return response()->json(['tenant' => self::serialize($tenant)]);
    }

    private function tenant(): Tenant
    {
        $tenantId = $this->tenantContext->currentTenantId();
        $tenant = $tenantId === null ? null : Tenant::query()->find($tenantId);

        if (! $tenant instanceof Tenant) {
            throw MissingTenantContext::forModel(Tenant::class);
        }

        return $tenant;
    }

    /**
     * @return array{id: int, name: string, slug: string, country_code: string, currency_code: string, locale: string|null}
     */
    private static function serialize(Tenant $tenant): array
    {
        $locale = $tenant->settings['locale'] ?? null;

        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'country_code' => $tenant->country_code,
            'currency_code' => $tenant->currency_code,
            'locale' => is_string($locale) ? $locale : null,
        ];
    }
}
