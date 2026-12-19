<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Controllers;

use FountainTrade\Channels\Contracts\ProductChannelStatus;
use FountainTrade\Channels\Services\ChannelProductRow;
use FountainTrade\Channels\Services\ChannelProducts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class ChannelProductsController
{
    public function __construct(private ChannelProducts $products) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        $term = $request->query('term');
        $category = $request->query('category');
        $after = $request->query('after');
        $term = is_string($term) && $term !== '' ? $term : null;
        $categoryId = is_string($category) && ctype_digit($category) && $category !== '0' ? (int) $category : null;
        $afterId = is_string($after) && ctype_digit($after) ? (int) $after : null;
        $onlyProblems = $request->query('problems') === '1';

        $page = $this->products->page($term, $categoryId, $afterId, $onlyProblems);
        $payload = [
            'rows' => array_map($this->row(...), $page->rows),
            'next_cursor' => $page->nextCursor,
            'categories' => $this->products->categories(),
            'filters' => ['term' => $term, 'category' => $categoryId, 'problems' => $onlyProblems],
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload)->header('Cache-Control', 'no-store');
        }

        return Inertia::render('channels/products/Index', $payload);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(ChannelProductRow $row): array
    {
        return [
            'id' => $row->id,
            'sku' => $row->sku,
            'name' => $row->name,
            'category' => $row->category,
            'needs_attention' => $row->needsAttention,
            'channels' => array_map(static fn (ProductChannelStatus $status): array => [
                'channel' => $status->channel,
                'kind' => $status->kind,
                'name' => $status->name,
                'state' => $status->state,
                'reasons' => $status->reasons,
                'manage_url' => $status->manageUrl,
            ], $row->statuses),
        ];
    }
}
