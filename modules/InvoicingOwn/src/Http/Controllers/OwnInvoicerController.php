<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Invoicing\Contracts\Country\InvoiceCountryProfile;
use FountainTrade\Invoicing\Contracts\Country\ReadinessIssue;
use FountainTrade\InvoicingOwn\Activation\ActivationRefused;
use FountainTrade\InvoicingOwn\Activation\OwnInvoicerActivation;
use FountainTrade\InvoicingOwn\Http\Requests\ActivateOwnInvoicerRequest;
use FountainTrade\InvoicingOwn\Http\Requests\DeactivateOwnInvoicerRequest;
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

        try {
            $this->activation->activate(
                $actor instanceof User ? $actor->id : 0,
                array_values(array_map('strval', (array) $request->validated('declarations'))),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ActivationRefused $refused) {
            throw ValidationException::withMessages([
                'declarations' => $this->refusal($refused),
            ]);
        }

        return $this->respond($request, (string) __('invoicing-own::own.activated'));
    }

    public function deactivate(DeactivateOwnInvoicerRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('invoicing.own.manage');

        $actor = $request->user();
        $this->activation->deactivate($actor instanceof User ? $actor->id : 0, $request->ip(), $request->userAgent());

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

    private function refusal(ActivationRefused $refused): string
    {
        return match ($refused->reason) {
            'no_country_profile' => __('invoicing-own::own.errors.no_country_profile'),
            default => __('invoicing-own::own.errors.declarations_incomplete'),
        };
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
            'readiness' => array_map(
                static fn (ReadinessIssue $issue): array => ['code' => $issue->code, 'message' => __($issue->translationKey)],
                $profile->readiness($tenantId),
            ),
        ];
    }
}
