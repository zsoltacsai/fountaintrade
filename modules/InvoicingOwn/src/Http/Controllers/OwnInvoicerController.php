<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\ReadinessIssue;
use FountainTrade\InvoicingOwn\Activation\ActivationRefused;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Branding\BrandingManager;
use FountainTrade\InvoicingOwn\Http\Requests\ActivateOwnInvoicerRequest;
use FountainTrade\InvoicingOwn\Http\Requests\DeactivateOwnInvoicerRequest;
use FountainTrade\InvoicingOwn\Numbering\OwnSeriesManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class OwnInvoicerController
{
    public function __construct(
        private OwnInvoicerActivation $activation,
        private TenantContext $tenants,
        private OwnSeriesManager $series,
        private BrandingManager $branding,
    ) {}

    public function show(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('invoicing.own.manage');

        $payload = $this->payload();

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('invoicing/own/Settings', $payload);
    }

    public function activate(ActivateOwnInvoicerRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('invoicing.own.manage');

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            $this->activation->activate(
                $actor,
                (string) $request->validated('password'),
                array_values(array_map('strval', (array) $request->validated('declarations'))),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ActivationRefused $refused) {
            $this->fail($refused);
        }

        return $this->respond($request, (string) __('invoicing-own::own.activated'));
    }

    public function deactivate(DeactivateOwnInvoicerRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('invoicing.own.manage');

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        try {
            $this->activation->deactivate($actor, (string) $request->validated('password'), $request->ip(), $request->userAgent());
        } catch (ActivationRefused $refused) {
            $this->fail($refused);
        }

        return $this->respond($request, (string) __('invoicing-own::own.deactivated'));
    }

    private function respond(Request $request, string $message): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($this->payload());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    private function fail(ActivationRefused $refused): never
    {
        abort_if($refused->reason === 'not_authorized', 403);

        $field = $refused->reason === 'password_invalid' ? 'password' : 'declarations';

        throw ValidationException::withMessages([
            $field => match ($refused->reason) {
                'password_invalid' => __('invoicing-own::own.errors.password_invalid'),
                'no_country_profile' => __('invoicing-own::own.errors.no_country_profile'),
                'profile_not_enabled' => __('invoicing-own::own.errors.profile_not_enabled'),
                'declarations_not_approved' => __('invoicing-own::own.errors.declarations_not_approved'),
                default => __('invoicing-own::own.errors.declarations_incomplete'),
            },
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        $setting = $this->activation->settings();
        $profile = $this->activation->sellerProfile();
        $tenantId = (int) $this->tenants->currentTenantId();

        return [
            'active' => $setting?->isActive() === true,
            'activated_at' => $setting?->activated_at?->toIso8601String(),
            'issuance_enabled' => config('invoicing-own.issuance_enabled') === true,
            'declarations_version' => (string) config('invoicing-own.declarations_version'),
            'numbering_confirmed' => $this->series->numberingConfirmed(),
            'series' => array_map(OwnSeriesController::present(...), $this->series->all()),
            'branding' => OwnBrandingController::present($this->branding),
            'declarations_approved' => $this->activation->declarationsApproved(),
            'declarations' => $this->activation->requiredDeclarations(),
            'profile' => $profile === null ? null : $this->profilePayload($profile, $tenantId),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function profilePayload(InvoiceCountryProfile $profile, int $tenantId): array
    {
        $disclosure = $profile->disclosure();

        return [
            'country_code' => $profile->countryCode(),
            'version' => $profile->version(),
            'assurance' => $profile->assurance()->value,
            'performs' => array_map(__(...), $disclosure->performs),
            'does_not_perform' => array_map(__(...), $disclosure->doesNotPerform),
            'notices' => array_map(__(...), $disclosure->notices),
            'readiness' => array_map(
                static fn (ReadinessIssue $issue): array => ['code' => $issue->code, 'message' => __($issue->translationKey)],
                $profile->readiness($tenantId),
            ),
        ];
    }
}
