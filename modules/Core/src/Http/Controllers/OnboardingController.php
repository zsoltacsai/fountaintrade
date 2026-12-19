<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Http\Concerns\ChoosesResponseFormat;
use FountainTrade\Core\Onboarding\OnboardingWizard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class OnboardingController
{
    use ChoosesResponseFormat;

    public function __construct(private OnboardingWizard $wizard) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        $overview = $this->wizard->overview();

        if ($this->wantsJson($request)) {
            return response()->json($overview);
        }

        return Inertia::render('core/Onboarding', ['overview' => $overview]);
    }

    public function apply(Request $request, string $step): JsonResponse|RedirectResponse
    {
        $presented = $this->wizard->apply($step, $request->all(), $this->actor($request));

        if ($this->wantsJson($request)) {
            return response()->json(['step' => $presented]);
        }

        $this->toast('success', __('core::onboarding.page.saved'));

        return back();
    }

    public function skip(Request $request, string $step): JsonResponse|RedirectResponse
    {
        $presented = $this->wizard->skip($step, $this->actor($request));

        if ($this->wantsJson($request)) {
            return response()->json(['step' => $presented]);
        }

        return back();
    }

    public function dismiss(Request $request): JsonResponse|RedirectResponse
    {
        $this->wizard->dismiss($this->actor($request));

        if ($this->wantsJson($request)) {
            return response()->json($this->wizard->overview());
        }

        $this->toast('success', __('core::onboarding.page.dismissed'));

        return redirect()->route('dashboard');
    }

    public function restore(Request $request): JsonResponse|RedirectResponse
    {
        $this->wizard->restore($this->actor($request));

        if ($this->wantsJson($request)) {
            return response()->json($this->wizard->overview());
        }

        return redirect()->route('core.onboarding.index');
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();

        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
