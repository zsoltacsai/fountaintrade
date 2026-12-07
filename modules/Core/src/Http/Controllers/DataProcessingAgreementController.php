<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Authorization\TenantPermissions;
use FountainTrade\Core\Contracts\Legal\DataProcessingAgreement;
use FountainTrade\Core\Contracts\Legal\DpaAcceptance;
use FountainTrade\Core\Contracts\Legal\DpaAcceptances;
use FountainTrade\Core\Contracts\Legal\LegalDocument;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Http\Concerns\ChoosesResponseFormat;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class DataProcessingAgreementController
{
    use ChoosesResponseFormat;

    public function __construct(
        private DataProcessingAgreement $agreement,
        private DpaAcceptances $acceptances,
        private TenantContext $tenants,
        private TenantPermissions $permissions,
    ) {}

    public function show(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('core.settings.view');

        $tenantId = $this->tenantId();
        $document = $this->document($tenantId);
        $current = $this->acceptances->current($tenantId);
        $payload = [
            'document' => [
                'title' => $document->title,
                'html' => $document->html,
                'version' => $document->version,
                'updated_at' => $document->updatedAt,
                'reviewed' => $document->reviewed,
                'translated' => $document->translated,
                'sections' => $document->sections,
            ],
            'acceptance' => $current === null ? null : self::acceptance($current),
            'history' => array_map(self::acceptance(...), $this->acceptances->history($tenantId)),
            'can_accept' => $this->isOwner($request) && $current === null,
        ];

        if ($this->wantsJson($request)) {
            return response()->json($payload);
        }

        return Inertia::render('core/DataProcessingAgreement', $payload);
    }

    public function accept(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('core.settings.view');

        if (! $this->isOwner($request)) {
            $this->rejectWith($request, 403, __('core::dpa.owner_only'));
        }

        $user = $request->user();
        $acceptance = $this->acceptances->accept(
            $this->tenantId(),
            $user instanceof User ? $user->id : null,
            app()->getLocale(),
            DpaAcceptances::SOURCE_SETTINGS,
        );

        if ($this->wantsJson($request)) {
            return response()->json(['acceptance' => self::acceptance($acceptance)]);
        }

        $this->toast('success', __('core::dpa.accepted'));

        return back();
    }

    public function download(Request $request): Response
    {
        Gate::authorize('core.settings.view');

        $tenantId = $this->tenantId();
        $document = $this->document($tenantId);
        $acceptance = $this->acceptances->current($tenantId);
        $body = $document->reviewed ? '' : '> '.__('core::dpa.draft_notice')."\n\n";
        $body .= $document->markdown."\n";

        if ($acceptance !== null) {
            $body .= "\n---\n\n".__('core::dpa.download.accepted', [
                'version' => $acceptance->version,
                'date' => $acceptance->acceptedAt->toIso8601String(),
                'hash' => $acceptance->documentHash,
            ])."\n";
        }

        return response($body, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="data-processing-agreement-'.$document->version.'.md"',
        ]);
    }

    private function document(int $tenantId): LegalDocument
    {
        return $this->agreement->forTenant($tenantId, app()->getLocale()) ?? throw new NotFoundHttpException;
    }

    private function tenantId(): int
    {
        $id = $this->tenants->currentTenantId();

        if ($id === null || ! ctype_digit($id)) {
            throw MissingTenantContext::forModel(Tenant::class);
        }

        return (int) $id;
    }

    private function isOwner(Request $request): bool
    {
        $user = $request->user();

        return $user instanceof User && $this->permissions->hasRole($user, SystemRole::Owner);
    }

    /**
     * @return array<string, mixed>
     */
    private static function acceptance(DpaAcceptance $acceptance): array
    {
        return [
            'version' => $acceptance->version,
            'regime' => $acceptance->regime,
            'annex' => $acceptance->annex,
            'source' => $acceptance->source,
            'document_hash' => $acceptance->documentHash,
            'accepted_at' => $acceptance->acceptedAt->toIso8601String(),
            'user_id' => $acceptance->userId,
        ];
    }
}
