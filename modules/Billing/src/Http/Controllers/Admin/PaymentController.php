<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Controllers\Admin;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Events\WebhookReprocessed;
use FountainTrade\Billing\Http\Requests\ReasonRequest;
use FountainTrade\Billing\Models\ProviderSubscription;
use FountainTrade\Billing\Models\WebhookEvent;
use FountainTrade\Billing\Payments\DuplicateSubscriptionAlerts;
use FountainTrade\Billing\Payments\PaymentProviderRegistry;
use FountainTrade\Billing\Payments\WebhookReceiver;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final readonly class PaymentController
{
    private const array STATUSES = [WebhookEvent::RECEIVED, WebhookEvent::PROCESSED, WebhookEvent::IGNORED, WebhookEvent::FAILED];

    public function __construct(
        private PaymentProviderRegistry $providers,
        private WebhookReceiver $receiver,
        private FeatureFlags $features,
        private DuplicateSubscriptionAlerts $duplicates,
        private ConfigRepository $config,
        private Dispatcher $events,
    ) {}

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', '');
        $status = in_array($status, self::STATUSES, true) ? $status : '';

        $page = WebhookEvent::query()
            ->when($status !== '', static fn ($query) => $query->where('status', $status))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $counts = WebhookEvent::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $provider = $this->providers->active();
        $secrets = $this->config->get('billing.webhook_secrets', []);

        return Inertia::render('admin/billing/Payments', [
            'provider' => [
                'name' => $this->providers->configuredName(),
                'available' => $provider !== null,
                'mode' => $provider?->mode()->value,
                'secret_configured' => is_array($secrets) && $secrets !== [],
            ],
            'checkout_enabled' => $this->features->active('billing.checkout'),
            'duplicate_subscriptions' => $this->duplicates->open(),
            'counts' => array_map(static fn (string $key): int => (int) ($counts[$key] ?? 0), array_combine(self::STATUSES, self::STATUSES)),
            'filters' => ['status' => $status],
            'events' => [
                'data' => $page->getCollection()->map(static fn (WebhookEvent $event): array => [
                    'id' => $event->id,
                    'provider' => $event->provider,
                    'type' => $event->event_type,
                    'status' => $event->status,
                    'attempts' => $event->attempts,
                    'error_code' => $event->error_code,
                    'livemode' => $event->livemode,
                    'received_at' => $event->received_at->toIso8601String(),
                    'processed_at' => $event->processed_at?->toIso8601String(),
                ])->all(),
                'total' => $page->total(),
                'prev_page_url' => $page->previousPageUrl(),
                'next_page_url' => $page->nextPageUrl(),
            ],
            'drift' => ProviderSubscription::withoutTenantScope()
                ->whereNotNull('drift')
                ->orderBy('id')
                ->limit(50)
                ->get()
                ->map(static fn (ProviderSubscription $link): array => [
                    'tenant_id' => $link->tenant_id,
                    'provider_status' => $link->provider_status,
                    'drift' => $link->drift,
                    'last_reconciled_at' => $link->last_reconciled_at?->toIso8601String(),
                ])->all(),
        ]);
    }

    public function reprocess(ReasonRequest $request, string $event): RedirectResponse
    {
        $webhook = WebhookEvent::query()->whereKey((int) $event)->firstOrFail();

        if (! in_array($webhook->status, [WebhookEvent::FAILED, WebhookEvent::RECEIVED], true)) {
            return back()->with('status', 'billing-webhook-not-reprocessable');
        }

        $previous = $webhook->status;
        $webhook->forceFill(['status' => WebhookEvent::RECEIVED, 'error_code' => null])->save();

        $this->events->dispatch(new WebhookReprocessed(
            webhookEventId: $webhook->id,
            provider: $webhook->provider,
            eventType: $webhook->event_type,
            previousStatus: $previous,
            actorId: (int) $request->user()?->getAuthIdentifier(),
            reason: (string) $request->validated('reason'),
            occurredAt: CarbonImmutable::now(),
        ));

        $this->receiver->dispatch($webhook->id);

        return back()->with('status', 'billing-webhook-reprocessed');
    }
}
