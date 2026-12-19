<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Controllers\Admin;

use FountainTrade\Billing\Http\Requests\ReasonRequest;
use FountainTrade\Billing\Http\Requests\StorePriceVersionRequest;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Billing\Prices\InvalidPriceVersion;
use FountainTrade\Billing\Prices\PriceList;
use FountainTrade\Billing\Prices\PriceMatrix;
use FountainTrade\Billing\Prices\PriceVersionActivator;
use FountainTrade\Billing\Prices\PriceVersionCreator;
use FountainTrade\Billing\Prices\PriceVersionDiff;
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
        private PriceVersionActivator $activator,
        private PriceVersionDiff $diff,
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

        $activeVersion = $this->prices->activeVersion();

        return Inertia::render('admin/billing/Prices', [
            'versions' => $versions,
            'active_version' => $activeVersion,
            'items' => $this->matrix->items(),
            'currencies' => $this->matrix->currencies(),
            'active_prices' => $this->matrix->activeMajorAmounts(),
            'drafts' => $this->drafts($activeVersion),
            'activation_enabled' => $this->activator->enabled(),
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

    public function activate(ReasonRequest $request, int $version): RedirectResponse
    {
        try {
            $this->activator->activate($version, (int) $request->user()?->getAuthIdentifier(), (string) $request->validated('reason'));
        } catch (InvalidPriceVersion $exception) {
            return back()->withErrors(['version' => $this->versionError($exception)]);
        }

        return back()->with('status', 'billing-price-version-activated');
    }

    public function discard(ReasonRequest $request, int $version): RedirectResponse
    {
        try {
            $this->activator->discard($version, (int) $request->user()?->getAuthIdentifier(), (string) $request->validated('reason'));
        } catch (InvalidPriceVersion $exception) {
            return back()->withErrors(['version' => $this->versionError($exception)]);
        }

        return back()->with('status', 'billing-price-version-discarded');
    }

    /**
     * @return list<array{version: int, rows: int, changed: list<array{key: string, currency: string, cycle: string, from: string, to: string}>, added: int, missing: int, activatable: bool}>
     */
    private function drafts(?int $activeVersion): array
    {
        $active = Price::query()->where('price_version', $activeVersion ?? 0)->get();
        $drafts = [];

        $versions = Price::query()
            ->where('status', Price::STATUS_DRAFT)
            ->distinct()
            ->orderBy('price_version')
            ->pluck('price_version');

        foreach ($versions as $value) {
            $version = (int) $value;
            $rows = Price::query()->where('status', Price::STATUS_DRAFT)->where('price_version', $version)->orderBy('id')->get();
            $comparison = $this->diff->compare($active, $rows);

            $drafts[] = [
                'version' => $version,
                'rows' => $rows->count(),
                'changed' => $comparison['changed'],
                'added' => $comparison['added'],
                'missing' => $comparison['missing'],
                'activatable' => $comparison['missing'] === 0 && ($activeVersion === null || $version > $activeVersion),
            ];
        }

        return $drafts;
    }

    private function versionError(InvalidPriceVersion $exception): string
    {
        return match ($exception->reason) {
            InvalidPriceVersion::DISABLED => __('billing::prices.errors.version.disabled'),
            InvalidPriceVersion::NOT_FOUND => __('billing::prices.errors.version.not_found'),
            InvalidPriceVersion::NOT_DRAFT => __('billing::prices.errors.version.not_draft'),
            InvalidPriceVersion::NOT_NEWER => __('billing::prices.errors.version.not_newer'),
            default => __('billing::prices.errors.version.incomplete'),
        };
    }
}
