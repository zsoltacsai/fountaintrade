<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Http;

use Carbon\CarbonImmutable;
use FountainTrade\ChannelsFeeds\Http\Requests\FeedScopeRequest;
use FountainTrade\ChannelsFeeds\Http\Requests\FeedSelectionRequest;
use FountainTrade\ChannelsFeeds\Models\FeedPromotion;
use FountainTrade\ChannelsFeeds\Services\FeedGate;
use FountainTrade\ChannelsFeeds\Services\FeedProductRow;
use FountainTrade\ChannelsFeeds\Services\FeedPromotions;
use FountainTrade\ChannelsFeeds\Services\FeedSelections;
use FountainTrade\ChannelsFeeds\Services\FeedSelectionSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class FeedSelectionController
{
    public function __construct(
        private FeedSelections $selections,
        private FeedPromotions $promotions,
    ) {}

    public function index(Request $request, int $profile): InertiaResponse|JsonResponse
    {
        $term = $request->query('term');
        $category = $request->query('category');
        $after = $request->query('after');
        $term = is_string($term) && $term !== '' ? $term : null;
        $categoryId = is_string($category) && ctype_digit($category) && $category !== '0' ? (int) $category : null;
        $afterId = is_string($after) && ctype_digit($after) ? (int) $after : null;

        $onlyProblems = $request->query('problems') === '1';

        $page = $this->selections->page($profile, $term, $categoryId, $afterId, $onlyProblems);
        $promotions = $this->promotions->forProducts(array_map(static fn (FeedProductRow $row): int => $row->id, $page->rows));
        $payload = [
            'profile' => $this->selections->describe($profile),
            'rows' => array_map(fn (FeedProductRow $row): array => $this->row($row) + ['promotion' => $this->promotion($promotions[$row->id] ?? null)], $page->rows),
            'next_cursor' => $page->nextCursor,
            'summary' => $this->summary($this->selections->summary($profile)),
            'categories' => $this->selections->categories(),
            'filters' => ['term' => $term, 'category' => $categoryId, 'problems' => $onlyProblems],
            'can_manage' => Gate::allows(FeedGate::MANAGE),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload)->header('Cache-Control', 'no-store');
        }

        return Inertia::render('channels/feeds/Products', $payload);
    }

    public function apply(FeedSelectionRequest $request, int $profile): RedirectResponse|JsonResponse
    {
        /** @var list<int> $ids */
        $ids = array_values(array_map(intval(...), (array) $request->input('product_ids', [])));
        $changed = $this->selections->apply($profile, $ids, $request->string('action')->toString());

        return $this->done($request, $profile, $changed);
    }

    public function applyToFilter(FeedSelectionRequest $request, int $profile): RedirectResponse|JsonResponse
    {
        $term = $request->input('term');
        $category = $request->input('category_id');

        $changed = $this->selections->applyToFilter(
            $profile,
            is_string($term) ? $term : null,
            is_numeric($category) ? (int) $category : null,
            $request->string('action')->toString(),
        );

        return $this->done($request, $profile, $changed);
    }

    public function scope(FeedScopeRequest $request, int $profile): RedirectResponse|JsonResponse
    {
        /** @var list<int> $categoryIds */
        $categoryIds = array_values(array_map(intval(...), (array) $request->input('category_ids', [])));
        $this->selections->setScope($profile, $request->string('scope')->toString(), $categoryIds);

        return $this->done($request, $profile, 0);
    }

    private function done(Request $request, int $profile, int $changed): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['changed' => $changed, 'summary' => $this->summary($this->selections->summary($profile))])->header('Cache-Control', 'no-store');
        }

        return redirect()->back(fallback: route('channels.feeds.products', $profile));
    }

    /**
     * @return array{price: string, currency: string, starts_at: string|null, ends_at: string|null, active: bool}|null
     */
    private function promotion(?FeedPromotion $promotion): ?array
    {
        if ($promotion === null) {
            return null;
        }

        return [
            'price' => $promotion->price()->majorAmount(),
            'currency' => $promotion->currency_code,
            'starts_at' => $promotion->starts_at?->toIso8601String(),
            'ends_at' => $promotion->ends_at?->toIso8601String(),
            'active' => $promotion->isActiveAt(CarbonImmutable::now()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(FeedProductRow $row): array
    {
        return [
            'id' => $row->id,
            'sku' => $row->sku,
            'name' => $row->name,
            'category' => $row->category,
            'price' => $row->price,
            'in_feed' => $row->inFeed,
            'reasons' => $row->reasons,
            'warnings' => $row->warnings,
        ];
    }

    /**
     * @return array{in_feed: int, left_out: int, total: int, problems: ?int, warnings: ?int}
     */
    private function summary(FeedSelectionSummary $summary): array
    {
        return ['in_feed' => $summary->inFeed, 'left_out' => $summary->leftOut, 'total' => $summary->total, 'problems' => $summary->problems, 'warnings' => $summary->warnings];
    }
}
