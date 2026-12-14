<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Controllers;

use FountainTrade\Channels\Http\Requests\ProductIdRequest;
use FountainTrade\Channels\Http\Requests\ProductSearchRequest;
use FountainTrade\Channels\Services\Connections;
use FountainTrade\Channels\Services\LinkRow;
use FountainTrade\Channels\Services\ProductLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class ProductLinkController
{
    private const array OUTCOMES = [
        'excluded' => 'channels::channels.links.outcome.excluded',
        'removed' => 'channels::channels.links.outcome.removed',
    ];

    public function __construct(private ProductLinks $links, private Connections $connections) {}

    public function index(Request $request, int $connection): InertiaResponse|JsonResponse
    {
        $detail = $this->connections->get($connection);
        $page = $this->links->list(
            $connection,
            $request->query('status') === null ? null : $request->string('status')->toString(),
            $request->string('term')->toString(),
            $request->integer('page', 1),
            $request->integer('per_page', 25),
        );

        $payload = [
            'connection' => ['id' => $detail->id, 'name' => $detail->name],
            'links' => array_map(static fn (LinkRow $row): array => [
                'id' => $row->id,
                'product_id' => $row->productId,
                'product_sku' => $row->productSku,
                'product_name' => $row->productName,
                'external_id' => $row->externalId,
                'external_sku' => $row->externalSku,
                'status' => $row->status->value,
                'matched_by' => $row->matchedBy,
            ], $page->rows),
            'total' => $page->total,
            'page' => $page->page,
            'per_page' => $page->perPage,
            'filters' => ['status' => $request->string('status')->toString(), 'term' => $request->string('term')->toString()],
            'can_manage' => Gate::allows(ProductLinks::MANAGE),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload)->header('Cache-Control', 'no-store');
        }

        return Inertia::render('channels/links/Index', $payload);
    }

    public function exclude(ProductIdRequest $request, int $connection): RedirectResponse|JsonResponse
    {
        $this->links->exclude($connection, $request->integer('product_id'));

        return $this->done($request, $connection, 'excluded');
    }

    public function destroy(Request $request, int $connection, int $link): RedirectResponse|JsonResponse
    {
        $this->links->remove($link);

        return $this->done($request, $connection, 'removed');
    }

    public function search(ProductSearchRequest $request, int $connection): JsonResponse
    {
        return response()->json(['products' => $this->links->searchProducts($request->string('term')->toString())])->header('Cache-Control', 'no-store');
    }

    private function done(Request $request, int $connection, string $outcome): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['status' => $outcome])->header('Cache-Control', 'no-store');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(self::OUTCOMES[$outcome])]);

        return redirect()->route('channels.links.index', $connection);
    }
}
