<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Http\Controllers;

use App\Models\User;
use FountainTrade\InvoicingHu\Http\Requests\ApproveNavProductionRequest;
use FountainTrade\InvoicingHu\Http\Requests\ConfirmNavKeysRequest;
use FountainTrade\InvoicingHu\Keys\NavKeyRefused;
use FountainTrade\InvoicingHu\Keys\NavProductionApprovals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final readonly class NavProductionApprovalController
{
    public function __construct(private NavProductionApprovals $approvals) {}

    public function approve(ApproveNavProductionRequest $request): RedirectResponse|JsonResponse
    {
        $actor = $this->actor($request);

        try {
            $this->approvals->approve(
                $actor,
                (string) $request->validated('confirmation'),
                (string) $request->validated('current_password'),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (NavKeyRefused $refused) {
            $this->fail($refused);
        }

        return $this->respond($request, $actor, 'invoicing-hu::nav-keys.approval.approved');
    }

    public function revoke(ConfirmNavKeysRequest $request): RedirectResponse|JsonResponse
    {
        $actor = $this->actor($request);

        try {
            $this->approvals->revoke(
                $actor,
                (string) $request->validated('current_password'),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (NavKeyRefused $refused) {
            $this->fail($refused);
        }

        return $this->respond($request, $actor, 'invoicing-hu::nav-keys.approval.revoked');
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function respond(Request $request, User $actor, string $message): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['approval' => NavKeysController::approvalPayload($this->approvals->status($actor))]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => (string) __($message)]);

        return back();
    }

    private function fail(NavKeyRefused $refused): never
    {
        abort_if($refused->reason === NavKeyRefused::UNAVAILABLE, 403);

        $field = match ($refused->reason) {
            NavKeyRefused::PASSWORD_INVALID => 'current_password',
            NavKeyRefused::CONFIRMATION_MISMATCH => 'confirmation',
            default => 'login',
        };

        throw ValidationException::withMessages([
            $field => match ($refused->reason) {
                NavKeyRefused::PASSWORD_INVALID => __('invoicing-hu::nav-keys.errors.password_invalid'),
                NavKeyRefused::TWO_FACTOR_REQUIRED => __('invoicing-hu::nav-keys.errors.two_factor_required'),
                NavKeyRefused::CONFIRMATION_MISMATCH => __('invoicing-hu::nav-keys.errors.confirmation_mismatch'),
                NavKeyRefused::PRODUCTION_WORK_OPEN => __('invoicing-hu::nav-keys.errors.production_work_open'),
                default => __('invoicing-hu::nav-keys.errors.credentials_incomplete'),
            },
        ]);
    }
}
