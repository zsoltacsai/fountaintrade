<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use App\Models\User;
use FountainTrade\Core\Onboarding\OnboardingWizard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class OnboardingController
{
    public function __construct(private OnboardingWizard $wizard) {}

    public function index(): JsonResponse
    {
        return response()->json($this->wizard->overview());
    }

    public function apply(Request $request, string $step): JsonResponse
    {
        return response()->json(['step' => $this->wizard->apply($step, $request->all(), $this->actor($request))]);
    }

    public function skip(Request $request, string $step): JsonResponse
    {
        return response()->json(['step' => $this->wizard->skip($step, $this->actor($request))]);
    }

    public function dismiss(Request $request): JsonResponse
    {
        $this->wizard->dismiss($this->actor($request));

        return response()->json($this->wizard->overview());
    }

    public function restore(Request $request): JsonResponse
    {
        $this->wizard->restore($this->actor($request));

        return response()->json($this->wizard->overview());
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();

        abort_unless($actor instanceof User, 403);

        return $actor;
    }
}
