<?php

declare(strict_types=1);

namespace FountainTrade\Inventory\Http\Controllers;

use Carbon\CarbonImmutable;
use FountainTrade\Catalog\Contracts\ProductCatalog;
use FountainTrade\Inventory\Models\Location;
use FountainTrade\Inventory\Models\StockLot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class LotController
{
    private const int PAGE_SIZE = 50;

    private const int DEFAULT_DAYS = 30;

    private const array STATUSES = ['expiring', 'expired', 'all'];

    public function __construct(private ProductCatalog $products) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize('inventory.stock.view');

        $locations = Location::query()->where('active', true)->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $requested = $request->integer('location');
        $location = $requested > 0 ? $locations->firstWhere('id', $requested) : null;
        $location ??= $locations->first();
        $filters = self::filters($request);
        $today = now()->toDateString();

        $rows = [];
        $pagination = ['page' => 1, 'per_page' => self::PAGE_SIZE, 'total' => 0, 'last_page' => 1];
        $summary = ['expired' => 0, 'expiring' => 0];

        if ($location instanceof Location) {
            $horizon = now()->addDays($filters['days'])->toDateString();
            $summary = [
                'expired' => $this->base($location)->whereDate('expires_on', '<', $today)->count(),
                'expiring' => $this->base($location)->whereDate('expires_on', '>=', $today)->whereDate('expires_on', '<=', $horizon)->count(),
            ];

            $query = $this->base($location, false);

            match ($filters['status']) {
                'expired' => $query->whereDate('expires_on', '<', $today),
                'expiring' => $query->whereDate('expires_on', '<=', $horizon),
                default => null,
            };

            $page = $query->orderByRaw('expires_on is null')->orderBy('expires_on')->orderBy('id')->paginate(self::PAGE_SIZE)->withQueryString();
            $pagination = ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()];
            $resolved = $this->products->findMany(array_values(array_unique(array_map(static fn (StockLot $lot): int => $lot->product_id, $page->items()))));

            foreach ($page->items() as $lot) {
                $expiresOn = $lot->expires_on?->format('Y-m-d');
                $product = $resolved[$lot->product_id] ?? null;

                $rows[] = [
                    'id' => $lot->id,
                    'product_id' => $lot->product_id,
                    'sku' => $product?->sku,
                    'name' => $product?->name,
                    'lot_number' => $lot->lot_number,
                    'expires_on' => $expiresOn,
                    'expired' => $expiresOn !== null && $expiresOn < $today,
                    'days_left' => $expiresOn === null ? null : (int) CarbonImmutable::parse($today)->diffInDays(CarbonImmutable::parse($expiresOn), false),
                    'quantity' => $lot->quantity,
                ];
            }
        }

        $payload = [
            'locations' => $locations->map(static fn (Location $item): array => ['id' => $item->id, 'name' => $item->name])->values()->all(),
            'location' => $location instanceof Location ? ['id' => $location->id, 'name' => $location->name] : null,
            'lots' => $rows,
            'filters' => $filters,
            'pagination' => $pagination,
            'summary' => $summary,
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload);
        }

        return Inertia::render('inventory/Lots', $payload);
    }

    /**
     * @return array{status: string, days: int}
     */
    private static function filters(Request $request): array
    {
        $status = $request->query('status');
        $days = $request->integer('days');

        return [
            'status' => is_string($status) && in_array($status, self::STATUSES, true) ? $status : 'expiring',
            'days' => $days >= 1 && $days <= 365 ? $days : self::DEFAULT_DAYS,
        ];
    }

    /**
     * @return Builder<StockLot>
     */
    private function base(Location $location, bool $expiringOnly = true): Builder
    {
        $query = StockLot::query()->where('location_id', $location->id)->where('quantity', '>', 0);

        return $expiringOnly ? $query->whereNotNull('expires_on') : $query;
    }
}
