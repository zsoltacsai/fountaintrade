<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http\Controllers;

use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Http\ProductionErrors;
use FountainTrade\Manufacturing\Models\Bom;
use FountainTrade\Manufacturing\Models\BomOperation;
use FountainTrade\Manufacturing\Models\ProductionOrder;
use FountainTrade\Manufacturing\Routing\OperationInput;
use FountainTrade\Manufacturing\Routing\QualityCheckInput;
use FountainTrade\Manufacturing\Routing\QualityCheckWriter;
use FountainTrade\Manufacturing\Routing\RoutingPresenter;
use FountainTrade\Manufacturing\Routing\RoutingWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final readonly class RoutingController
{
    public function __construct(private RoutingWriter $routing, private QualityCheckWriter $quality) {}

    public function bomOperations(Bom $bom): JsonResponse
    {
        Gate::authorize('manufacturing.boms.view');

        return response()->json(['operations' => array_map(RoutingPresenter::bomOperation(...), array_values(BomOperation::query()->where('bom_id', $bom->id)->orderBy('line_no')->get()->all()))]);
    }

    public function replaceBomOperations(Request $request, Bom $bom): JsonResponse
    {
        Gate::authorize('manufacturing.boms.manage');

        $data = $request->validate([
            'operations' => ['present', 'array', 'max:'.RoutingWriter::MAX_OPERATIONS],
            'operations.*.name' => ['required', 'string', 'max:120'],
            'operations.*.planned_minutes' => ['required', 'integer', 'min:0', 'max:'.RoutingWriter::MAX_MINUTES],
        ]);

        $operations = $this->run(fn (): array => $this->routing->replaceBomOperations(
            $bom,
            array_map(static fn (array $row): OperationInput => new OperationInput((string) $row['name'], (int) $row['planned_minutes']), array_values($data['operations'])),
            $request->user()?->id,
        ));

        return response()->json(['operations' => array_map(RoutingPresenter::bomOperation(...), $operations)]);
    }

    public function start(Request $request, ProductionOrder $order, int $operation): JsonResponse
    {
        Gate::authorize('manufacturing.orders.complete');

        $started = $this->run(fn () => $this->routing->start($order, $operation, $request->user()?->id));

        return response()->json(['operation' => RoutingPresenter::orderOperation($started)]);
    }

    public function finish(Request $request, ProductionOrder $order, int $operation): JsonResponse
    {
        Gate::authorize('manufacturing.orders.complete');

        $data = $request->validate(['actual_minutes' => ['nullable', 'integer', 'min:0', 'max:'.RoutingWriter::MAX_MINUTES]]);
        $finished = $this->run(fn () => $this->routing->finish($order, $operation, isset($data['actual_minutes']) ? (int) $data['actual_minutes'] : null, $request->user()?->id));

        return response()->json(['operation' => RoutingPresenter::orderOperation($finished)]);
    }

    public function qualityCheck(Request $request, ProductionOrder $order): JsonResponse
    {
        Gate::authorize('manufacturing.orders.complete');

        $data = $request->validate([
            'operation_key' => ['required', 'string', 'max:64'],
            'completion_id' => ['nullable', 'integer'],
            'inspected_quantity' => ['required', 'string', 'max:20'],
            'accepted_quantity' => ['required', 'string', 'max:20'],
            'rejected_quantity' => ['required', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $check = $this->run(fn () => $this->quality->record($order, new QualityCheckInput(
            (string) $data['operation_key'],
            (string) $data['inspected_quantity'],
            (string) $data['accepted_quantity'],
            (string) $data['rejected_quantity'],
            isset($data['completion_id']) ? (int) $data['completion_id'] : null,
            isset($data['note']) ? (string) $data['note'] : null,
        ), $request->user()?->id));

        return response()->json(['quality_check' => RoutingPresenter::qualityCheck($check)], 201);
    }

    private function run(callable $action): mixed
    {
        try {
            return $action();
        } catch (InvalidProduction $exception) {
            throw ProductionErrors::toValidation($exception);
        }
    }
}
