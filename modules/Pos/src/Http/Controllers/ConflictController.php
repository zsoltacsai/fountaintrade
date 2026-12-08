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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final readonly class ConflictController
{
    public function __construct(private OfflineSynchronizer $sync) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('pos.devices.manage');

        $status = ConflictStatus::tryFrom((string) $request->query('status', ConflictStatus::Pending->value)) ?? ConflictStatus::Pending;

        return response()->json([
            'conflicts' => OfflineConflict::query()
                ->where('status', $status->value)
                ->orderBy('id')
                ->limit(200)
                ->get()
                ->map(fn (OfflineConflict $conflict): array => $this->serialize($conflict))
                ->all(),
        ]);
    }

    public function accept(Request $request, int $conflict): JsonResponse
    {
        Gate::authorize('pos.devices.manage');

        $model = OfflineConflict::query()->findOrFail($conflict);

        if ($model->status !== ConflictStatus::Pending) {
            return response()->json(['code' => 'already_resolved', 'message' => 'The conflict is already resolved.'], 409);
        }

        if (! $model->reason->acceptable()) {
            return response()->json(['code' => 'not_acceptable', 'message' => 'This conflict cannot be accepted; reject it.'], 422);
        }

        $result = $this->sync->accept($model, $this->actorId($request));

        if ($result->outcome === SyncOutcome::Conflict) {
            return response()->json(['code' => 'still_in_conflict', 'conflict' => $this->serialize($model->refresh())], 422);
        }

        return response()->json(['conflict' => $this->serialize($model->refresh())]);
    }

    public function reject(RejectConflictRequest $request, int $conflict): JsonResponse
    {
        Gate::authorize('pos.devices.manage');

        $model = OfflineConflict::query()->findOrFail($conflict);

        if ($model->status !== ConflictStatus::Pending) {
            return response()->json(['code' => 'already_resolved', 'message' => 'The conflict is already resolved.'], 409);
        }

        $this->sync->reject($model, $this->actorId($request), $request->validated('note'));

        return response()->json(['conflict' => $this->serialize($model->refresh())]);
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
        unset($payload['receipt_token']);

        return [
            'id' => $conflict->id,
            'kind' => $conflict->kind->value,
            'reason' => $conflict->reason->value,
            'detail' => $conflict->detail,
            'status' => $conflict->status->value,
            'acceptable' => $conflict->reason->acceptable(),
            'device_id' => $conflict->device_id,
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
