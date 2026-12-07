<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Controllers\Admin;

use FountainTrade\Billing\Http\Requests\StorePriceVersionRequest;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Billing\Prices\PriceList;
use FountainTrade\Billing\Prices\PriceMatrix;
use FountainTrade\Billing\Prices\PriceVersionCreator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final readonly class PriceController
{
    public function __construct(
        private PriceMatrix $matrix,
        private PriceList $prices,
        private PriceVersionCreator $creator,
    ) {}

    public function index(): Response
    {
        $versions = Price::query()
            ->select('price_version', 'status', DB::raw('count(*) as rows_count'), DB::raw('min(valid_from) as valid_from'), DB::raw('min(created_at) as created_at'))
            ->groupBy('price_version', 'status')
            ->orderByDesc('price_version')
            ->get()
            ->map(static fn (Price $row): array => [
                'version' => (int) $row->price_version,
                'status' => $row->status,
                'rows' => (int) $row->getAttribute('rows_count'),
                'valid_from' => $row->getAttribute('valid_from'),
                'created_at' => $row->getAttribute('created_at'),
            ])
            ->all();

        return Inertia::render('admin/billing/Prices', [
            'versions' => $versions,
            'active_version' => $this->prices->activeVersion(),
            'items' => $this->matrix->items(),
            'currencies' => $this->matrix->currencies(),
            'active_prices' => $this->matrix->activeMajorAmounts(),
        ]);
    }

    public function store(StorePriceVersionRequest $request): RedirectResponse
    {
        $this->creator->createDraft(
            $request->matrix(),
            (int) $request->user()?->getAuthIdentifier(),
            (string) $request->validated('reason'),
        );

        return back()->with('status', 'billing-price-version-created');
    }
}
