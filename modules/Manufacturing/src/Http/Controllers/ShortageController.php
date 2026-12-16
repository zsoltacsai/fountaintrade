<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Http\Controllers;

use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use FountainTrade\Manufacturing\Contracts\InvalidProduction;
use FountainTrade\Manufacturing\Contracts\MaterialRequirements;
use FountainTrade\Manufacturing\Contracts\MaterialShortageLine;
use FountainTrade\Manufacturing\Http\ProductionErrors;
use FountainTrade\Manufacturing\Support\CsvCell;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class ShortageController
{
    public const int MAX_EXPORT_ROWS = 10000;

    public const int MAX_VIEW_ROWS = 1000;

    private const int EXPORT_CHUNK = 500;

    public function __construct(
        private MaterialRequirements $requirements,
        private ProductCatalog $products,
        private LocationDirectory $locations,
    ) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.view');

        $expand = $request->boolean('expand');
        $shortages = $this->shortages($expand);
        $payload = [
            'lines' => $this->rows(array_slice($shortages, 0, self::MAX_VIEW_ROWS)),
            'expand' => $expand,
            'total' => count($shortages),
            'truncated' => count($shortages) > self::MAX_VIEW_ROWS,
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('manufacturing/Shortages', $payload);
    }

    public function export(Request $request): StreamedResponse|JsonResponse
    {
        Gate::authorize('manufacturing.orders.view');

        $lines = $this->shortages($request->boolean('expand'));

        if (count($lines) > self::MAX_EXPORT_ROWS) {
            return response()->json(['message' => __('manufacturing::shortages.export_too_large', ['max' => self::MAX_EXPORT_ROWS]), 'errors' => ['export' => ['export_too_large']]], 422);
        }

        return response()->streamDownload(function () use ($lines): void {
            $handle = fopen('php://output', 'wb');

            if ($handle === false) {
                return;
            }

            fwrite($handle, CsvCell::BYTE_ORDER_MARK);
            fputcsv($handle, ['sku', 'name', 'location', 'required', 'free', 'shortage', 'needed_by', 'orders'], ',', '"', '');

            foreach (array_chunk($lines, self::EXPORT_CHUNK) as $chunk) {
                foreach ($this->rows($chunk) as $row) {
                    fputcsv($handle, array_map(CsvCell::neutralize(...), [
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

                flush();
            }

            fclose($handle);
        }, 'manufacturing-shortages.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return list<MaterialShortageLine>
     */
    private function shortages(bool $expand): array
    {
        try {
            return $this->requirements->shortages($expand);
        } catch (InvalidProduction $exception) {
            throw ProductionErrors::toValidation($exception);
        }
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
