<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use FountainTrade\Core\Contracts\Legal\LegalDocument;
use FountainTrade\Core\Contracts\Legal\TenantPrivacyTemplates;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequests;
use FountainTrade\Core\Contracts\Tenancy\MissingTenantContext;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Http\Concerns\ChoosesResponseFormat;
use FountainTrade\Core\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class PrivacyTemplateController
{
    use ChoosesResponseFormat;

    public function __construct(
        private TenantPrivacyTemplates $templates,
        private PrivacyRequests $requests,
        private TenantContext $tenants,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('core.privacy.manage');

        $tenantId = $this->tenantId();
        $templates = [];

        foreach ($this->templates->keys() as $key) {
            $document = $this->templates->forTenant($tenantId, $key, app()->getLocale());

            if ($document !== null) {
                $templates[] = [
                    'key' => $key,
                    'title' => $document->title,
                    'html' => $document->html,
                    'version' => $document->version,
                    'updated_at' => $document->updatedAt,
                    'reviewed' => $document->reviewed,
                    'translated' => $document->translated,
                ];
            }
        }

        if ($this->wantsJson($request)) {
            return response()->json(['templates' => $templates]);
        }

        return Inertia::render('core/PrivacyTemplates', ['templates' => $templates]);
    }

    public function download(string $template): Response
    {
        Gate::authorize('core.privacy.manage');

        $document = $this->templates->forTenant($this->tenantId(), $template, app()->getLocale()) ?? throw new NotFoundHttpException;

        return $this->markdown($document, $template.'-'.$document->version);
    }

    public function requestResponses(int $privacyRequest): Response
    {
        Gate::authorize('core.privacy.manage');

        $tenantId = $this->tenantId();
        $found = $this->requests->find($privacyRequest, $tenantId) ?? throw new NotFoundHttpException;
        $document = $this->templates->forTenant($tenantId, TenantPrivacyTemplates::REQUEST_RESPONSES, app()->getLocale(), $found) ?? throw new NotFoundHttpException;

        return $this->markdown($document, 'privacy-request-'.$found->id.'-response-letters');
    }

    private function markdown(LegalDocument $document, string $name): Response
    {
        $body = $document->reviewed ? '' : '> '.__('core::templates.download.draft_line')."\n\n";
        $body .= $document->markdown."\n";

        return response($body, 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'.md"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function tenantId(): int
    {
        $id = $this->tenants->currentTenantId();

        if ($id === null || ! ctype_digit($id)) {
            throw MissingTenantContext::forModel(Tenant::class);
        }

        return (int) $id;
    }
}
