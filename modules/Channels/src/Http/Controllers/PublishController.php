<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Controllers;

use FountainTrade\Channels\Http\Requests\ProductSearchRequest;
use FountainTrade\Channels\Http\Requests\PublishProductsRequest;
use FountainTrade\Channels\Services\ProductPublisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

final readonly class PublishController
{
    public function __construct(private ProductPublisher $publisher) {}

    public function candidates(ProductSearchRequest $request, int $connection): JsonResponse
    {
        return response()->json(['data' => $this->publisher->candidates($connection, $request->string('term')->toString())])->header('Cache-Control', 'no-store');
    }

    public function store(PublishProductsRequest $request, int $connection): JsonResponse|RedirectResponse
    {
        $result = $this->publisher->request($connection, array_values(array_map('intval', $request->array('product_ids'))));

        return $request->inertia() ? back() : response()->json($result->toArray(), 202)->header('Cache-Control', 'no-store');
    }
}
