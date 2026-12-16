<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Controllers;

use FountainTrade\Channels\Http\Requests\GoLiveRequest;
use FountainTrade\Channels\Http\Requests\OutboundSettingsRequest;
use FountainTrade\Channels\Services\Connections;
use FountainTrade\Channels\Services\DeviationRow;
use FountainTrade\Channels\Services\OutboundControl;
use FountainTrade\Inventory\Contracts\LocationData;
use FountainTrade\Inventory\Contracts\LocationDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class OutboundController
{
    private const array OUTCOMES = [
        'saved' => 'channels::channels.outbound.outcome.saved',
        'live' => 'channels::channels.outbound.outcome.live',
    ];

    public function __construct(private OutboundControl $control, private Connections $connections, private LocationDirectory $locations) {}

    public function show(Request $request, int $connection): InertiaResponse|JsonResponse
    {
        $detail = $this->connections->get($connection);
        $status = $this->control->status($connection, $request->integer('page', 1), $request->integer('per_page', 25));

        $payload = [
            'connection' => ['id' => $detail->id, 'name' => $detail->name, 'mode' => $detail->mode->value, 'status' => $detail->status->value],
            'settings' => [
                'location_ids' => $status->settings->locationIds,
                'reserve_mode' => $status->settings->reserveMode,
                'reserve' => $status->settings->reserve,
                'delay' => $status->settings->delaySeconds,
                'rate_limit' => $status->settings->rateLimitPerMinute,
                'price_sync' => $status->settings->priceSync,
                'price_source' => $status->settings->priceSource,
            ],
            'locations' => array_map(static fn (LocationData $location): array => ['id' => $location->id, 'name' => $location->name], $this->locations->all()),
            'deviations' => array_map(static fn (DeviationRow $row): array => [
                'item_id' => $row->itemId,
                'kind' => $row->kind,
                'product_id' => $row->productId,
                'sku' => $row->productSku,
                'external_id' => $row->externalId,
                'quantity' => $row->quantityToSend,
            ], $status->deviations),
            'deviation_total' => $status->deviationTotal,
            'pending' => $status->pending,
            'failed' => $status->failed,
            'live_reasons' => OutboundControl::LIVE_REASONS,
            'can_settings' => Gate::allows(Connections::SETTINGS),
            'can_manage' => Gate::allows(Connections::MANAGE),
        ];

        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload)->header('Cache-Control', 'no-store');
        }

        return Inertia::render('channels/outbound/Show', $payload);
    }

    public function update(OutboundSettingsRequest $request, int $connection): RedirectResponse|JsonResponse
    {
        $this->control->configure(
            $connection,
            array_values(array_map('intval', $request->array('location_ids'))),
            $request->string('reserve_mode')->toString(),
            $request->string('reserve')->toString(),
            $request->integer('delay'),
            $request->integer('rate_limit'),
            $request->boolean('price_sync'),
            $request->string('price_source')->toString(),
        );

        return $this->done($request, $connection, 'saved');
    }

    public function live(GoLiveRequest $request, int $connection): RedirectResponse|JsonResponse
    {
        $this->control->goLive($connection, $request->string('reason')->toString());

        return $this->done($request, $connection, 'live');
    }

    private function done(Request $request, int $connection, string $outcome): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['status' => $outcome])->header('Cache-Control', 'no-store');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(self::OUTCOMES[$outcome])]);

        return redirect()->route('channels.outbound.show', $connection);
    }
}
