<?php

declare(strict_types=1);

namespace FountainTrade\Ai\Http\Controllers;

use App\Models\User;
use Carbon\CarbonImmutable;
use FountainTrade\Ai\Models\ActionProposal;
use FountainTrade\Ai\Proposals\ProposalRefused;
use FountainTrade\Ai\Proposals\ProposalService;
use FountainTrade\Ai\Proposals\ProposalStatus;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class ActionProposalController
{
    private const int RECENT_LIMIT = 20;

    public function __construct(private ProposalService $proposals, private TenantContext $tenant) {}

    public function index(Request $request): InertiaResponse
    {
        Gate::authorize(ProposalService::APPROVE_PERMISSION);

        $userId = $this->user($request)->id;

        $pending = ActionProposal::query()
            ->where('user_id', $userId)
            ->where('status', ProposalStatus::Pending->value)
            ->where('expires_at', '>', CarbonImmutable::now())
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $recent = ActionProposal::query()
            ->where('user_id', $userId)
            ->where(static function ($query): void {
                $query->where('status', '!=', ProposalStatus::Pending->value)
                    ->orWhere('expires_at', '<=', CarbonImmutable::now());
            })
            ->orderByDesc('id')
            ->limit(self::RECENT_LIMIT)
            ->get();

        return Inertia::render('ai/Actions', [
            'pending' => $pending->map(fn (ActionProposal $proposal): array => [
                'id' => $proposal->id,
                'action' => $proposal->action,
                'preview' => $this->proposals->preview($proposal),
                'created_at' => $proposal->created_at->toIso8601String(),
                'expires_at' => $proposal->expires_at->toIso8601String(),
            ])->values()->all(),
            'recent' => $recent->map(static fn (ActionProposal $proposal): array => [
                'id' => $proposal->id,
                'action' => $proposal->action,
                'status' => $proposal->status === ProposalStatus::Pending ? ProposalStatus::Expired->value : $proposal->status->value,
                'reason' => $proposal->failure_reason,
                'decided_at' => $proposal->decided_at?->toIso8601String(),
                'created_at' => $proposal->created_at->toIso8601String(),
            ])->values()->all(),
        ]);
    }

    public function approve(Request $request, int $proposal): RedirectResponse
    {
        Gate::authorize(ProposalService::APPROVE_PERMISSION);

        try {
            $this->proposals->approve($this->tenantId(), $proposal, $this->user($request));
        } catch (ProposalRefused $exception) {
            throw $this->failure($exception);
        }

        return redirect()->route('ai.actions.index');
    }

    public function reject(Request $request, int $proposal): RedirectResponse
    {
        Gate::authorize(ProposalService::APPROVE_PERMISSION);

        try {
            $this->proposals->reject($this->tenantId(), $proposal, $this->user($request));
        } catch (ProposalRefused $exception) {
            throw $this->failure($exception);
        }

        return redirect()->route('ai.actions.index');
    }

    private function failure(ProposalRefused $exception): ValidationException
    {
        $key = 'ai::ai.actions.errors.'.$exception->reason;
        $message = __($key);

        return ValidationException::withMessages([
            'proposal' => $message === $key ? __('ai::ai.actions.errors.failed') : $message,
        ]);
    }

    private function tenantId(): int
    {
        return (int) $this->tenant->currentTenantId();
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
