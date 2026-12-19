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

    /**
     * @var array<string, string>
     */
    private const array MESSAGES = [
        'not_found' => 'ai::ai.actions.errors.not_found',
        'not_pending' => 'ai::ai.actions.errors.not_pending',
        'expired' => 'ai::ai.actions.errors.expired',
        'feature_disabled' => 'ai::ai.actions.errors.feature_disabled',
        'module_not_entitled' => 'ai::ai.actions.errors.module_not_entitled',
        'permission_denied' => 'ai::ai.actions.errors.permission_denied',
        'stock_insufficient' => 'ai::ai.actions.errors.stock_insufficient',
        'location_inactive' => 'ai::ai.actions.errors.location_inactive',
        'product_missing' => 'ai::ai.actions.errors.product_missing',
        'movement_invalid' => 'ai::ai.actions.errors.movement_invalid',
        'state_changed' => 'ai::ai.actions.errors.state_changed',
        'unknown_action' => 'ai::ai.actions.errors.unknown_action',
    ];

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
        return ValidationException::withMessages([
            'proposal' => __(self::MESSAGES[$exception->reason] ?? 'ai::ai.actions.errors.failed'),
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
