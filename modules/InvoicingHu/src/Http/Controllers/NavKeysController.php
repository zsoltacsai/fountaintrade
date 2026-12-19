<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Http\Controllers;

use App\Models\User;
use FountainTrade\Invoicing\Contracts\NavEnvironment;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\InvoicingHu\Http\Requests\ConfirmNavKeysRequest;
use FountainTrade\InvoicingHu\Http\Requests\SubmitNavKeysRequest;
use FountainTrade\InvoicingHu\Keys\NavKeyAttempt;
use FountainTrade\InvoicingHu\Keys\NavKeyManager;
use FountainTrade\InvoicingHu\Keys\NavKeyRefused;
use FountainTrade\InvoicingHu\Keys\NavKeyStatus;
use FountainTrade\InvoicingHu\Keys\NavProductionApprovals;
use FountainTrade\InvoicingHu\Keys\NavProductionApprovalStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class NavKeysController
{
    public function __construct(private NavKeyManager $keys, private NavProductionApprovals $approvals) {}

    public function show(Request $request): InertiaResponse|JsonResponse
    {
        $actor = $this->actor($request);
        $payload = $this->payload($actor);

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('invoicing/hu/NavKeys', $payload);
    }

    public function submit(SubmitNavKeysRequest $request, string $environment): RedirectResponse|JsonResponse
    {
        $actor = $this->actor($request);
        $values = [];

        foreach (NavTechnicalUserCredentials::FIELDS as $field) {
            $values[$field] = (string) $request->validated($field);
        }

        try {
            $attempt = $this->keys->submit(
                $actor,
                $this->environment($environment),
                $values,
                (string) $request->validated('current_password'),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (NavKeyRefused $refused) {
            $this->fail($refused);
        }

        return $this->respond($request, $actor, $attempt);
    }

    public function verify(ConfirmNavKeysRequest $request, string $environment): RedirectResponse|JsonResponse
    {
        $actor = $this->actor($request);

        try {
            $attempt = $this->keys->verifyPending(
                $actor,
                $this->environment($environment),
                (string) $request->validated('current_password'),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (NavKeyRefused $refused) {
            $this->fail($refused);
        }

        return $this->respond($request, $actor, $attempt);
    }

    public function discard(ConfirmNavKeysRequest $request, string $environment): RedirectResponse|JsonResponse
    {
        $actor = $this->actor($request);

        try {
            $this->keys->discardPending(
                $actor,
                $this->environment($environment),
                (string) $request->validated('current_password'),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (NavKeyRefused $refused) {
            $this->fail($refused);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($this->payload($actor));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => (string) __('invoicing-hu::nav-keys.discarded')]);

        return back();
    }

    public function revoke(ConfirmNavKeysRequest $request, string $environment): RedirectResponse|JsonResponse
    {
        $actor = $this->actor($request);

        try {
            $this->keys->revoke(
                $actor,
                $this->environment($environment),
                (string) $request->validated('current_password'),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (NavKeyRefused $refused) {
            $this->fail($refused);
        }

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($this->payload($actor));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => (string) __('invoicing-hu::nav-keys.revoked')]);

        return back();
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function environment(string $value): NavEnvironment
    {
        return NavEnvironment::tryFrom($value) ?? abort(404);
    }

    private function respond(Request $request, User $actor, NavKeyAttempt $attempt): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json([
                ...$this->payload($actor),
                'attempt' => ['activated' => $attempt->activated, 'outcome' => $attempt->outcome?->value, 'code' => $attempt->code],
            ]);
        }

        Inertia::flash('toast', $attempt->activated
            ? ['type' => 'success', 'message' => (string) __('invoicing-hu::nav-keys.activated')]
            : ['type' => 'error', 'message' => (string) __('invoicing-hu::nav-keys.verification_failed')]);

        return back();
    }

    private function fail(NavKeyRefused $refused): never
    {
        abort_if($refused->reason === NavKeyRefused::UNAVAILABLE, 403);

        $field = $refused->reason === NavKeyRefused::PASSWORD_INVALID ? 'current_password' : 'login';

        throw ValidationException::withMessages([
            $field => match ($refused->reason) {
                NavKeyRefused::PASSWORD_INVALID => __('invoicing-hu::nav-keys.errors.password_invalid'),
                NavKeyRefused::TWO_FACTOR_REQUIRED => __('invoicing-hu::nav-keys.errors.two_factor_required'),
                NavKeyRefused::TAX_NUMBER_MISMATCH => __('invoicing-hu::nav-keys.errors.tax_number_mismatch'),
                NavKeyRefused::NOTHING_PENDING => __('invoicing-hu::nav-keys.errors.nothing_pending'),
                NavKeyRefused::SOFTWARE_NOT_READY => __('invoicing-hu::nav-keys.errors.software_not_ready'),
                default => __('invoicing-hu::nav-keys.errors.credentials_incomplete'),
            },
        ]);
    }

    /**
     * @return array{platform_enabled: bool, approved: bool, approved_at: ?string, legal_name: string, tax_number: ?string, open_work: int}
     */
    public static function approvalPayload(NavProductionApprovalStatus $status): array
    {
        return [
            'platform_enabled' => $status->platformEnabled,
            'approved' => $status->approved,
            'approved_at' => $status->approvedAt?->toIso8601String(),
            'legal_name' => $status->legalName,
            'tax_number' => $status->taxNumber,
            'open_work' => $status->openWork,
        ];
    }

    /**
     * @return array{environments: array<string, array<string, mixed>>, production_approval: array<string, mixed>}
     */
    private function payload(User $actor): array
    {
        try {
            $statuses = $this->keys->status($actor);
            $approval = $this->approvals->status($actor);
        } catch (NavKeyRefused) {
            abort(403);
        }

        return [
            'production_approval' => self::approvalPayload($approval),
            'environments' => array_map(static fn (NavKeyStatus $status): array => [
                'available' => $status->available,
                'configured' => $status->configured,
                'changed_at' => $status->changedAt?->toIso8601String(),
                'verified_at' => $status->verifiedAt?->toIso8601String(),
                'pending' => $status->pending,
                'last_attempt_code' => $status->lastAttemptCode,
                'last_attempt_at' => $status->lastAttemptAt?->toIso8601String(),
            ], $statuses),
        ];
    }
}
