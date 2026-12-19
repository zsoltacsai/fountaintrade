<?php

declare(strict_types=1);

namespace FountainTrade\ReceiptData\Http\Controllers;

use App\Models\User;
use FountainTrade\Invoicing\Contracts\NavTechnicalUserCredentials;
use FountainTrade\ReceiptData\Http\Requests\ApproveProductionRequest;
use FountainTrade\ReceiptData\Http\Requests\ConfirmProductionRequest;
use FountainTrade\ReceiptData\Http\Requests\SubmitProductionCredentialsRequest;
use FountainTrade\ReceiptData\Services\ReceiptProductionApprovals;
use FountainTrade\ReceiptData\Services\ReceiptProductionApprovalStatus;
use FountainTrade\ReceiptData\Services\ReceiptProductionCredentialManager;
use FountainTrade\ReceiptData\Services\ReceiptProductionRefused;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final readonly class ReceiptProductionController
{
    public function __construct(
        private ReceiptProductionApprovals $approvals,
        private ReceiptProductionCredentialManager $credentials,
    ) {}

    /**
     * @return array{platform_enabled: bool, approved: bool, approved_at: ?string, legal_name: string, tax_number: ?string, open_work: int, credentials_configured: bool, credentials_verified_at: ?string}|null
     */
    public function stateFor(?Authenticatable $actor): ?array
    {
        if (! $actor instanceof User) {
            return null;
        }

        try {
            return self::payload($this->approvals->status($actor));
        } catch (ReceiptProductionRefused) {
            return null;
        }
    }

    public function approve(ApproveProductionRequest $request): RedirectResponse|JsonResponse
    {
        $actor = $this->actor($request);

        try {
            $this->approvals->approve($actor, (string) $request->validated('confirmation'), (string) $request->validated('current_password'), $request->ip(), $request->userAgent());
        } catch (ReceiptProductionRefused $refused) {
            $this->fail($refused);
        }

        return $this->respond($request, $actor, 'receipt-data::production.approval.approved');
    }

    public function revokeApproval(ConfirmProductionRequest $request): RedirectResponse|JsonResponse
    {
        $actor = $this->actor($request);

        try {
            $this->approvals->revoke($actor, (string) $request->validated('current_password'), $request->ip(), $request->userAgent());
        } catch (ReceiptProductionRefused $refused) {
            $this->fail($refused);
        }

        return $this->respond($request, $actor, 'receipt-data::production.approval.revoked');
    }

    public function saveCredentials(SubmitProductionCredentialsRequest $request): RedirectResponse|JsonResponse
    {
        $actor = $this->actor($request);
        $values = [];

        foreach (NavTechnicalUserCredentials::FIELDS as $field) {
            $values[$field] = (string) $request->validated($field);
        }

        try {
            $this->credentials->submit($actor, $values, (string) $request->validated('current_password'), $request->ip(), $request->userAgent());
        } catch (ReceiptProductionRefused $refused) {
            $this->fail($refused);
        }

        return $this->respond($request, $actor, 'receipt-data::production.credentials.saved');
    }

    public function revokeCredentials(ConfirmProductionRequest $request): RedirectResponse|JsonResponse
    {
        $actor = $this->actor($request);

        try {
            $this->credentials->revoke($actor, (string) $request->validated('current_password'), $request->ip(), $request->userAgent());
        } catch (ReceiptProductionRefused $refused) {
            $this->fail($refused);
        }

        return $this->respond($request, $actor, 'receipt-data::production.credentials.revoked');
    }

    /**
     * @return array{platform_enabled: bool, approved: bool, approved_at: ?string, legal_name: string, tax_number: ?string, open_work: int, credentials_configured: bool, credentials_verified_at: ?string}
     */
    private static function payload(ReceiptProductionApprovalStatus $status): array
    {
        return [
            'platform_enabled' => $status->platformEnabled,
            'approved' => $status->approved,
            'approved_at' => $status->approvedAt?->toIso8601String(),
            'legal_name' => $status->legalName,
            'tax_number' => $status->taxNumber,
            'open_work' => $status->openWork,
            'credentials_configured' => $status->credentialsConfigured,
            'credentials_verified_at' => $status->credentialsVerifiedAt?->toIso8601String(),
        ];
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
            return response()->json(['production' => $this->stateFor($actor)]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => (string) __($message)]);

        return back();
    }

    private function fail(ReceiptProductionRefused $refused): never
    {
        abort_if($refused->reason === ReceiptProductionRefused::UNAVAILABLE, 403);

        $field = match ($refused->reason) {
            ReceiptProductionRefused::PASSWORD_INVALID => 'current_password',
            ReceiptProductionRefused::CONFIRMATION_MISMATCH => 'confirmation',
            ReceiptProductionRefused::TAX_NUMBER_MISMATCH => 'tax_number',
            default => 'production',
        };

        throw ValidationException::withMessages([
            $field => __('receipt-data::production.errors.'.$refused->reason),
        ]);
    }
}
