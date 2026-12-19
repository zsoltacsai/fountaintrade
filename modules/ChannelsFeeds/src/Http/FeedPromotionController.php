<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Http;

use FountainTrade\ChannelsFeeds\Http\Requests\FeedPromotionRequest;
use FountainTrade\ChannelsFeeds\Services\FeedPromotions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final readonly class FeedPromotionController
{
    public function __construct(private FeedPromotions $promotions) {}

    public function store(FeedPromotionRequest $request, int $product): RedirectResponse|JsonResponse
    {
        $this->promotions->set(
            $product,
            $request->string('price')->toString(),
            $request->filled('starts_at') ? $request->string('starts_at')->toString() : null,
            $request->filled('ends_at') ? $request->string('ends_at')->toString() : null,
        );

        return $this->done($request, 'saved');
    }

    public function destroy(Request $request, int $product): RedirectResponse|JsonResponse
    {
        $this->promotions->clear($product);

        return $this->done($request, 'cleared');
    }

    private function done(Request $request, string $status): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['status' => $status])->header('Cache-Control', 'no-store');
        }

        return redirect()->back(fallback: '/app/channels/feeds');
    }
}
