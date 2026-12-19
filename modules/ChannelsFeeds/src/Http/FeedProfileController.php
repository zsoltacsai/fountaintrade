<?php

declare(strict_types=1);

namespace FountainTrade\ChannelsFeeds\Http;

use Carbon\CarbonImmutable;
use FountainTrade\ChannelsFeeds\Http\Requests\CreateFeedProfileRequest;
use FountainTrade\ChannelsFeeds\Services\FeedGate;
use FountainTrade\ChannelsFeeds\Services\FeedProfileCreated;
use FountainTrade\ChannelsFeeds\Services\FeedProfiles;
use FountainTrade\ChannelsFeeds\Services\FeedProfileSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class FeedProfileController
{
    public const string FLASH_KEY = 'feed_url';

    public const string FLASH_STOCK_KEY = 'feed_stock_url';

    private const array OUTCOMES = [
        'created' => 'channels-feeds::feeds.outcome.created',
        'rotated' => 'channels-feeds::feeds.outcome.rotated',
        'enabled' => 'channels-feeds::feeds.outcome.enabled',
        'disabled' => 'channels-feeds::feeds.outcome.disabled',
        'deleted' => 'channels-feeds::feeds.outcome.deleted',
    ];

    public function __construct(private FeedProfiles $profiles) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        $payload = [
            'profiles' => array_map($this->row(...), $this->profiles->list()),
            'can_manage' => Gate::allows(FeedGate::MANAGE),
            'limit' => FeedProfiles::LIMIT,
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload)->header('Cache-Control', 'no-store');
        }

        return Inertia::render('channels/feeds/Index', $payload);
    }

    public function store(CreateFeedProfileRequest $request): RedirectResponse|JsonResponse
    {
        $created = $this->profiles->create(
            $request->string('name')->toString(),
            $request->string('locale')->toString(),
            $request->string('currency_code')->toString(),
            $request->string('link_template')->toString(),
            $request->string('image_template')->toString(),
            $request->boolean('only_in_stock'),
            $request->has('scope') ? $request->string('scope')->toString() : 'all',
            $request->has('format') ? $request->string('format')->toString() : FeedProfiles::FORMAT_GOOGLE_MERCHANT,
            $request->filled('default_brand') ? $request->string('default_brand')->toString() : null,
            $request->filled('shipping_delay_days') ? $request->integer('shipping_delay_days') : null,
            $request->filled('additional_image_template') ? $request->string('additional_image_template')->toString() : null,
            $request->integer('additional_image_count'),
        );

        return $this->revealed($request, $created, 'created', 201);
    }

    public function rotate(Request $request, int $profile): RedirectResponse|JsonResponse
    {
        return $this->revealed($request, $this->profiles->rotate($profile), 'rotated');
    }

    public function enable(Request $request, int $profile): RedirectResponse|JsonResponse
    {
        $this->profiles->setEnabled($profile, true);

        return $this->done($request, 'enabled');
    }

    public function disable(Request $request, int $profile): RedirectResponse|JsonResponse
    {
        $this->profiles->setEnabled($profile, false);

        return $this->done($request, 'disabled');
    }

    public function destroy(Request $request, int $profile): RedirectResponse|JsonResponse
    {
        $this->profiles->delete($profile);

        return $this->done($request, 'deleted');
    }

    private function revealed(Request $request, FeedProfileCreated $created, string $outcome, int $status = 200): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['id' => $created->id, 'url' => $created->url, 'stock_url' => $created->stockUrl], $status)->header('Cache-Control', 'no-store');
        }

        Inertia::flash(self::FLASH_KEY, $created->url);
        Inertia::flash(self::FLASH_STOCK_KEY, $created->stockUrl);
        Inertia::flash('toast', ['type' => 'success', 'message' => __(self::OUTCOMES[$outcome])]);

        return redirect()->route('channels.feeds.index');
    }

    private function done(Request $request, string $outcome): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['status' => $outcome])->header('Cache-Control', 'no-store');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(self::OUTCOMES[$outcome])]);

        return redirect()->route('channels.feeds.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(FeedProfileSummary $profile): array
    {
        return [
            'id' => $profile->id,
            'name' => $profile->name,
            'format' => $profile->format,
            'locale' => $profile->locale,
            'currency_code' => $profile->currencyCode,
            'only_in_stock' => $profile->onlyInStock,
            'enabled' => $profile->enabled,
            'scope' => $profile->scope,
            'default_brand' => $profile->defaultBrand,
            'shipping_delay_days' => $profile->shippingDelayDays,
            'additional_image_template' => $profile->additionalImageTemplate,
            'additional_image_count' => $profile->additionalImageCount,
            'token_rotated_at' => $profile->tokenRotatedAt instanceof CarbonImmutable ? $profile->tokenRotatedAt->toIso8601String() : null,
        ];
    }
}
