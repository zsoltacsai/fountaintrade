<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http\Controllers;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Manufacturing\Contracts\MaterialRequirements;
use FountainTrade\Manufacturing\Contracts\MaterialShortageLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class ShortageController
{
    public function __construct(
        private MaterialRequirements $requirements,
        private ProductCatalog $products,
        private LocationDirectory $locations,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.view');

        $expand = $request->boolean('expand');
        $payload = ['lines' => $this->rows($this->requirements->shortages($expand)), 'expand' => $expand];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('manufacturing/Shortages', $payload);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('manufacturing.orders.view');

        $rows = $this->rows($this->requirements->shortages($request->boolean('expand')));

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'wb');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['sku', 'name', 'location', 'required', 'free', 'shortage', 'needed_by', 'orders'], ',', '"', '');

            foreach ($rows as $row) {
                fputcsv($handle, array_map(self::cell(...), [
                    $row['product']['sku'],
                    $row['product']['name'],
                    $row['location']['name'],
                    $row['required_quantity'],
                    $row['free_quantity'],
                    $row['shortage_quantity'],
                    $row['needed_by'],
                    implode(' ', $row['order_ids']),
                ]), ',', '"', '');
            }

            fclose($handle);
        }, 'manufacturing-shortages.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private static function cell(mixed $value): string
    {
        $text = (string) ($value ?? '');

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$text : $text;
    }

    /**
     * @param  list<MaterialShortageLine>  $lines
     * @return list<array<string, mixed>>
     */
    private function rows(array $lines): array
    {
        $products = $this->products->findMany(array_values(array_unique(array_map(static fn (MaterialShortageLine $line): int => $line->productId, $lines))));
        $names = [];

        foreach ($this->locations->all() as $location) {
            $names[$location->id] = $location->name;
        }

        return array_map(static fn (MaterialShortageLine $line): array => [
            'product' => ['id' => $line->productId, 'sku' => ($products[$line->productId] ?? null)?->sku, 'name' => ($products[$line->productId] ?? null)?->name, 'unit' => ($products[$line->productId] ?? null)?->unit],
            'location' => ['id' => $line->locationId, 'name' => $names[$line->locationId] ?? null],
            'required_quantity' => $line->requiredQuantity,
            'free_quantity' => $line->freeQuantity,
            'shortage_quantity' => $line->shortageQuantity,
            'needed_by' => $line->neededBy,
            'order_ids' => $line->orderIds,
        ], $lines);
    }
}
