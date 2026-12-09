<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Http\Controllers;

use App\Models\User;
use FountainTrade\Pos\Http\Requests\RejectConflictRequest;
use FountainTrade\Pos\Models\OfflineConflict;
use FountainTrade\Pos\Offline\ConflictStatus;
use FountainTrade\Pos\Offline\OfflineSynchronizer;
use FountainTrade\Pos\Offline\SyncOutcome;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class ConflictController
{
    public function __construct(private OfflineSynchronizer $sync) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('pos.devices.manage');

        $status = ConflictStatus::tryFrom((string) $request->query('status', ConflictStatus::Pending->value)) ?? ConflictStatus::Pending;

        $conflicts = OfflineConflict::query()
            ->with('device')
            ->where('status', $status->value)
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->map(fn (OfflineConflict $conflict): array => $this->serialize($conflict))
            ->all();

        if ($this->wantsJson($request)) {
            return response()->json(['conflicts' => $conflicts]);
        }

        return Inertia::render('pos/Conflicts', [
            'conflicts' => $conflicts,
            'status' => $status->value,
            'statuses' => array_map(static fn (ConflictStatus $case): string => $case->value, ConflictStatus::cases()),
            'window_hours' => OfflineSynchronizer::WINDOW_HOURS,
            'pending_count' => OfflineConflict::query()->where('status', ConflictStatus::Pending->value)->count(),
        ]);
    }

    public function accept(Request $request, int $conflict): JsonResponse|RedirectResponse
    {
        Gate::authorize('pos.devices.manage');

        $model = OfflineConflict::query()->findOrFail($conflict);

        if ($model->status !== ConflictStatus::Pending) {
            return $this->failure($request, 'already_resolved', 'The conflict is already resolved.', 409, 'pos::pos.conflicts.already_resolved');
        }

        if (! $model->reason->acceptable()) {
            return $this->failure($request, 'not_acceptable', 'This conflict cannot be accepted; reject it.', 422, 'pos::pos.conflicts.not_acceptable');
        }

        $result = $this->sync->accept($model, $this->actorId($request));

        if ($result === null) {
            return $this->failure($request, 'already_resolved', 'The conflict is already resolved.', 409, 'pos::pos.conflicts.already_resolved');
        }

        if ($result->outcome === SyncOutcome::Conflict) {
            if (! $this->wantsJson($request)) {
                Inertia::flash('toast', ['type' => 'error', 'message' => __('pos::pos.conflicts.still_in_conflict')]);

                return redirect()->back(fallback: route('pos.conflicts.index'));
            }

            return response()->json(['code' => 'still_in_conflict', 'conflict' => $this->serialize($model->refresh())], 422);
        }

        if (! $this->wantsJson($request)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('pos::pos.conflicts.accepted')]);

            return redirect()->back(fallback: route('pos.conflicts.index'));
        }

        return response()->json(['conflict' => $this->serialize($model->refresh())]);
    }

    public function reject(RejectConflictRequest $request, int $conflict): JsonResponse|RedirectResponse
    {
        Gate::authorize('pos.devices.manage');

        $model = OfflineConflict::query()->findOrFail($conflict);

        if ($model->status !== ConflictStatus::Pending) {
            return $this->failure($request, 'already_resolved', 'The conflict is already resolved.', 409, 'pos::pos.conflicts.already_resolved');
        }

        if (! $this->sync->reject($model, $this->actorId($request), $request->validated('note'))) {
            return $this->failure($request, 'already_resolved', 'The conflict is already resolved.', 409, 'pos::pos.conflicts.already_resolved');
        }

        if (! $this->wantsJson($request)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('pos::pos.conflicts.rejected')]);

            return redirect()->back(fallback: route('pos.conflicts.index'));
        }

        return response()->json(['conflict' => $this->serialize($model->refresh())]);
    }

    private function wantsJson(Request $request): bool
    {
        return $request->wantsJson() && ! $request->inertia();
    }

    private function failure(Request $request, string $code, string $message, int $status, string $translationKey): JsonResponse|RedirectResponse
    {
        if ($this->wantsJson($request)) {
            return response()->json(['code' => $code, 'message' => $message], $status);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => __($translationKey)]);

        return redirect()->back(fallback: route('pos.conflicts.index'));
    }

    private function actorId(Request $request): ?int
    {
        $user = $request->user();

        return $user instanceof User ? $user->id : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(OfflineConflict $conflict): array
    {
        $payload = $conflict->payload;
        unset($payload['receipt_token'], $payload['receipt_email']);

        return [
            'id' => $conflict->id,
            'kind' => $conflict->kind->value,
            'reason' => $conflict->reason->value,
            'detail' => $conflict->detail,
            'status' => $conflict->status->value,
            'acceptable' => $conflict->reason->acceptable(),
            'device_id' => $conflict->device_id,
            'device_name' => $conflict->device->name,
            'location_id' => $conflict->location_id,
            'client_uuid' => $conflict->client_uuid,
            'device_sequence' => $conflict->device_sequence,
            'payload' => $payload,
            'sale_id' => $conflict->sale_id,
            'return_id' => $conflict->return_id,
            'resolved_by' => $conflict->resolved_by,
            'resolved_at' => $conflict->resolved_at?->toIso8601String(),
            'resolution_note' => $conflict->resolution_note,
            'created_at' => $conflict->created_at->toIso8601String(),
        ];
    }
}
