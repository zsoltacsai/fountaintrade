<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Http\Controllers;

use App\Models\User;
use FountainTrade\Invoicing\Contracts\InvoiceAppearance;
use FountainTrade\InvoicingOwn\Branding\BrandingManager;
use FountainTrade\InvoicingOwn\Branding\BrandingRefused;
use FountainTrade\InvoicingOwn\Http\Requests\UpdateBrandingRequest;
use FountainTrade\InvoicingOwn\Http\Requests\UploadLogoRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final readonly class OwnBrandingController
{
    public function __construct(private BrandingManager $branding) {}

    public function update(UpdateBrandingRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('invoicing.own.manage');

        try {
            $this->branding->updateTexts(
                $this->actor($request)->id,
                $request->validated('footer_text') === null ? null : (string) $request->validated('footer_text'),
                InvoiceAppearance::from((string) $request->validated('default_appearance')),
            );
        } catch (BrandingRefused $refused) {
            $this->fail($refused, 'footer_text');
        }

        return $this->respond($request, (string) __('invoicing-own::own.branding.updated'));
    }

    public function storeLogo(UploadLogoRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('invoicing.own.manage');

        $file = $request->file('logo');
        abort_if($file === null, 422);

        try {
            $this->branding->storeLogo($this->actor($request)->id, (string) file_get_contents($file->getRealPath()));
        } catch (BrandingRefused $refused) {
            $this->fail($refused, 'logo');
        }

        return $this->respond($request, (string) __('invoicing-own::own.branding.logo_saved'));
    }

    public function destroyLogo(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('invoicing.own.manage');

        $this->branding->removeLogo($this->actor($request)->id);

        return $this->respond($request, (string) __('invoicing-own::own.branding.logo_removed'));
    }

    public function showLogo(): Response
    {
        Gate::authorize('invoicing.own.manage');

        $sha = $this->branding->current()->logoSha256;
        $logo = $sha === null ? null : $this->branding->logo($sha);
        abort_if($logo === null, 404);

        return response($logo->contents, 200, [
            'Content-Type' => $logo->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function respond(Request $request, string $message): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['branding' => self::present($this->branding)]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    private function fail(BrandingRefused $refused, string $field): never
    {
        throw ValidationException::withMessages([
            $field => match ($refused->reason) {
                'logo_too_large' => __('invoicing-own::own.branding.errors.logo_too_large'),
                'logo_type_not_allowed' => __('invoicing-own::own.branding.errors.logo_type_not_allowed'),
                'logo_dimensions_not_allowed' => __('invoicing-own::own.branding.errors.logo_dimensions_not_allowed'),
                'footer_too_long' => __('invoicing-own::own.branding.errors.footer_too_long'),
                'feature_disabled', 'package_not_entitled', 'not_authorized' => __('invoicing-own::own.branding.errors.not_permitted'),
                default => __('invoicing-own::own.branding.errors.logo_unreadable'),
            },
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function present(BrandingManager $manager): array
    {
        $branding = $manager->current();

        return [
            'footer_text' => $branding->footerText,
            'default_appearance' => $branding->defaultAppearance->value,
            'has_logo' => $branding->logoSha256 !== null,
        ];
    }
}
