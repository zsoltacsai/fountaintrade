<?php

declare(strict_types=1);

namespace FountainTrade\Core\Http\Controllers;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Privacy\PersonalDataExportRenderer;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubject;
use FountainTrade\Core\Contracts\Privacy\PersonalDataSubjectRights;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequestData;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequests;
use FountainTrade\Core\Contracts\Privacy\PrivacyRequestType;
use FountainTrade\Core\Contracts\Tenancy\TenantContext;
use FountainTrade\Core\Http\Concerns\ChoosesResponseFormat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

final readonly class PrivacyRequestController
{
    use ChoosesResponseFormat;

    public const array CHANNELS = ['email', 'phone', 'in_person', 'post', 'web'];

    public const array REJECTION_REASONS = ['identity_unverified', 'manifestly_unfounded', 'excessive', 'legal_retention', 'other'];

    public function __construct(
        private PrivacyRequests $requests,
        private PersonalDataSubjectRights $rights,
        private PersonalDataExportRenderer $renderer,
        private TenantContext $tenant,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('core.privacy.manage');

        $now = CarbonImmutable::now();
        $requests = array_map(
            fn (PrivacyRequestData $data): array => $this->serialize($data, $now),
            $this->requests->forTenant($this->tenantId()),
        );

        if ($this->wantsJson($request)) {
            return response()->json(['requests' => $requests]);
        }

        return Inertia::render('core/PrivacyRequests', [
            'requests' => $requests,
            'types' => array_map(static fn (PrivacyRequestType $type): string => $type->value, PrivacyRequestType::cases()),
            'channels' => self::CHANNELS,
            'rejectionReasons' => self::REJECTION_REASONS,
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('core.privacy.manage');

        $data = $request->validate([
            'type' => ['required', Rule::enum(PrivacyRequestType::class)],
            'subject_type' => ['required', 'string', 'max:48'],
            'subject_id' => ['required', 'integer', 'min:1'],
            'channel' => ['required', Rule::in(self::CHANNELS)],
        ]);

        $subject = new PersonalDataSubject((string) $data['subject_type'], (int) $data['subject_id'], $this->tenantId());

        if (! $this->rights->supports($subject->type) || ! $this->rights->subjectExists($subject)) {
            abort(404);
        }

        $created = $this->requests->open(
            $this->tenantId(),
            PrivacyRequestType::from((string) $data['type']),
            $subject->type,
            $subject->id,
            (string) $data['channel'],
            $request->user()?->getAuthIdentifier() === null ? null : (int) $request->user()->getAuthIdentifier(),
        );

        if ($this->wantsJson($request)) {
            return response()->json(['request' => $this->serialize($created, CarbonImmutable::now())], 201);
        }

        $this->toast('success', __('core::privacy.requests.opened'));

        return to_route('core.privacy-requests.index');
    }

    public function export(Request $request, int $privacyRequest): SymfonyResponse
    {
        Gate::authorize('core.privacy.manage');

        $found = $this->openRequest($privacyRequest);

        if (! in_array($found->type, [PrivacyRequestType::Access, PrivacyRequestType::Portability], true)) {
            abort(422);
        }

        $format = $request->query('format', 'json');
        $exports = $this->rights->export($this->subject($found), $found->id);
        $name = 'privacy-request-'.$found->id;

        return match ($format) {
            'csv' => new Response($this->renderer->csv($exports), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.$name.'.csv"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store',
            ]),
            default => new Response($this->renderer->json($exports), 200, [
                'Content-Type' => 'application/json; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="'.$name.'.json"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store',
            ]),
        };
    }

    public function erase(Request $request, int $privacyRequest): RedirectResponse|JsonResponse
    {
        Gate::authorize('core.privacy.manage');

        $found = $this->openRequest($privacyRequest);

        if ($found->type !== PrivacyRequestType::Erasure) {
            abort(422);
        }

        $outcomes = $this->rights->erase($this->subject($found), $found->id);
        $completed = $this->requests->complete(
            $found->id,
            $this->tenantId(),
            $this->actorId($request),
            ['erasure' => array_map(static fn ($outcome): array => $outcome->toArray(), $outcomes)],
        );

        if ($this->wantsJson($request)) {
            return response()->json(['request' => $this->serialize($completed, CarbonImmutable::now())]);
        }

        $this->toast('success', __('core::privacy.requests.erased'));

        return to_route('core.privacy-requests.index');
    }

    public function complete(Request $request, int $privacyRequest): RedirectResponse|JsonResponse
    {
        Gate::authorize('core.privacy.manage');

        $found = $this->openRequest($privacyRequest);

        if ($found->type === PrivacyRequestType::Erasure) {
            abort(422);
        }

        $completed = $this->requests->complete($found->id, $this->tenantId(), $this->actorId($request));

        if ($this->wantsJson($request)) {
            return response()->json(['request' => $this->serialize($completed, CarbonImmutable::now())]);
        }

        $this->toast('success', __('core::privacy.requests.completed'));

        return to_route('core.privacy-requests.index');
    }

    public function reject(Request $request, int $privacyRequest): RedirectResponse|JsonResponse
    {
        Gate::authorize('core.privacy.manage');

        $data = $request->validate(['reason' => ['required', Rule::in(self::REJECTION_REASONS)]]);
        $found = $this->openRequest($privacyRequest);
        $rejected = $this->requests->reject($found->id, $this->tenantId(), $this->actorId($request), (string) $data['reason']);

        if ($this->wantsJson($request)) {
            return response()->json(['request' => $this->serialize($rejected, CarbonImmutable::now())]);
        }

        $this->toast('success', __('core::privacy.requests.rejected'));

        return to_route('core.privacy-requests.index');
    }

    public function extend(Request $request, int $privacyRequest): RedirectResponse|JsonResponse
    {
        Gate::authorize('core.privacy.manage');

        $found = $this->openRequest($privacyRequest);
        $extended = $this->requests->extend($found->id, $this->tenantId(), $this->actorId($request));

        if ($this->wantsJson($request)) {
            return response()->json(['request' => $this->serialize($extended, CarbonImmutable::now())]);
        }

        $this->toast('success', __('core::privacy.requests.extended'));

        return to_route('core.privacy-requests.index');
    }

    private function openRequest(int $id): PrivacyRequestData
    {
        $found = $this->requests->find($id, $this->tenantId()) ?? abort(404);

        if ($found->status->isClosed()) {
            abort(409);
        }

        return $found;
    }

    private function subject(PrivacyRequestData $request): PersonalDataSubject
    {
        return new PersonalDataSubject($request->subjectType, (int) $request->subjectId, $this->tenantId());
    }

    private function tenantId(): int
    {
        return (int) $this->tenant->currentTenantId();
    }

    private function actorId(Request $request): ?int
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(PrivacyRequestData $data, CarbonImmutable $now): array
    {
        return [
            'id' => $data->id,
            'type' => $data->type->value,
            'status' => $data->status->value,
            'subject_type' => $data->subjectType,
            'subject_id' => $data->subjectId,
            'regime' => $data->regime,
            'channel' => $data->channel,
            'received_at' => $data->receivedAt->toIso8601String(),
            'due_at' => $data->effectiveDueAt()->toIso8601String(),
            'extended' => $data->extendedUntil !== null,
            'completed_at' => $data->completedAt?->toIso8601String(),
            'rejection_reason' => $data->rejectionReason,
            'overdue' => $data->isOverdue($now),
            'days_left' => $data->status->isClosed() ? null : (int) $now->diffInDays($data->effectiveDueAt(), false),
            'outcome' => $data->outcome,
        ];
    }
}
