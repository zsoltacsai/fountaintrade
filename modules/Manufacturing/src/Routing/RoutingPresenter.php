<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Routing;

use FountainTrade\Manufacturing\Models\BomOperation;
use FountainTrade\Manufacturing\Models\OrderOperation;
use FountainTrade\Manufacturing\Models\QualityCheck;

final class RoutingPresenter
{
    /**
     * @return array<string, int|string>
     */
    public static function bomOperation(BomOperation $operation): array
    {
        return ['id' => $operation->id, 'line_no' => $operation->line_no, 'name' => $operation->name, 'planned_minutes' => $operation->planned_minutes];
    }

    /**
     * @return array<string, int|string|null>
     */
    public static function orderOperation(OrderOperation $operation): array
    {
        return [
            'id' => $operation->id,
            'line_no' => $operation->line_no,
            'name' => $operation->name,
            'planned_minutes' => $operation->planned_minutes,
            'status' => $operation->status,
            'started_at' => $operation->started_at?->toIso8601String(),
            'finished_at' => $operation->finished_at?->toIso8601String(),
            'actual_minutes' => $operation->actual_minutes,
        ];
    }

    /**
     * @return array<string, int|string|null>
     */
    public static function qualityCheck(QualityCheck $check): array
    {
        return [
            'id' => $check->id,
            'completion_id' => $check->completion_id,
            'inspected_quantity' => $check->inspected_quantity,
            'accepted_quantity' => $check->accepted_quantity,
            'rejected_quantity' => $check->rejected_quantity,
            'note' => $check->note,
            'occurred_at' => $check->occurred_at->toIso8601String(),
        ];
    }
}
