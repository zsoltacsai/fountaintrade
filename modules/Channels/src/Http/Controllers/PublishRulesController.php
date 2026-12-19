<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Controllers;

use FountainTrade\Channels\Http\Requests\PublishAutoRequest;
use FountainTrade\Channels\Http\Requests\PublishScopeRequest;
use FountainTrade\Channels\Http\Requests\PublishSelectionRequest;
use FountainTrade\Channels\Http\Requests\PublishStartRequest;
use FountainTrade\Channels\Services\ProductLinks;
use FountainTrade\Channels\Services\PublishRow;
use FountainTrade\Channels\Services\PublishSelections;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class PublishRulesController
{
    public function __construct(private PublishSelections $selections) {}

    public function show(Request $request, int $connection): InertiaResponse|JsonResponse
    {
        $term = $request->query('term');
        $category = $request->query('category');
        $after = $request->query('after');
        $term = is_string($term) && $term !== '' ? $term : null;
        $categoryId = is_string($category) && ctype_digit($category) && $category !== '0' ? (int) $category : null;
        $afterId = is_string($after) && ctype_digit($after) ? (int) $after : null;
        $onlyProblems = $request->query('problems') === '1';

        $page = $this->selections->page($connection, $term, $categoryId, $afterId, $onlyProblems);
        $payload = [
            'connection' => $this->selections->describe($connection),
            'rows' => array_map($this->row(...), $page->rows),
            'next_cursor' => $page->nextCursor,
            'summary' => $this->selections->summary($connection)->toArray(),
            'categories' => $this->selections->categories($connection),
            'filters' => ['term' => $term, 'category' => $categoryId, 'problems' => $onlyProblems],
            'can_manage' => Gate::allows(ProductLinks::MANAGE),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload)->header('Cache-Control', 'no-store');
        }

        return Inertia::render('channels/publish/Show', $payload);
    }

    public function apply(PublishSelectionRequest $request, int $connection): RedirectResponse|JsonResponse
    {
        /** @var list<int> $ids */
        $ids = array_values(array_map(intval(...), (array) $request->input('product_ids', [])));
        $changed = $this->selections->apply($connection, $ids, $request->string('action')->toString());

        return $this->done($request, $connection, $changed);
    }

    public function applyToFilter(PublishSelectionRequest $request, int $connection): RedirectResponse|JsonResponse
    {
        $term = $request->input('term');
        $category = $request->input('category_id');

        $changed = $this->selections->applyToFilter(
            $connection,
            is_string($term) ? $term : null,
            is_numeric($category) ? (int) $category : null,
            $request->string('action')->toString(),
        );

        return $this->done($request, $connection, $changed);
    }

    public function scope(PublishScopeRequest $request, int $connection): RedirectResponse|JsonResponse
    {
        /** @var list<int> $categoryIds */
        $categoryIds = array_values(array_map(intval(...), (array) $request->input('category_ids', [])));
        $this->selections->setScope($connection, $request->string('scope')->toString(), $categoryIds);

        return $this->done($request, $connection, 0);
    }

    public function auto(PublishAutoRequest $request, int $connection): RedirectResponse|JsonResponse
    {
        $this->selections->setAuto($connection, $request->boolean('auto'));

        return $this->done($request, $connection, 0);
    }

    public function start(PublishStartRequest $request, int $connection): JsonResponse
    {
        $after = $request->input('after');
        $progress = $this->selections->start($connection, is_numeric($after) ? (int) $after : null);

        return response()->json($progress->toArray() + ['summary' => $this->selections->summary($connection)->toArray()], 202)->header('Cache-Control', 'no-store');
    }

    private function done(Request $request, int $connection, int $changed): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['changed' => $changed, 'summary' => $this->selections->summary($connection)->toArray()])->header('Cache-Control', 'no-store');
        }

        return redirect()->back(fallback: route('channels.publish.show', $connection));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(PublishRow $row): array
    {
        return [
            'id' => $row->id,
            'sku' => $row->sku,
            'name' => $row->name,
            'category' => $row->category,
            'selected' => $row->selected,
            'state' => $row->state,
            'reasons' => $row->reasons,
        ];
    }
}
