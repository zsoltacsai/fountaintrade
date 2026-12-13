<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Controllers;

use FountainTrade\Channels\Contracts\ConnectorRegistry;
use FountainTrade\Channels\Contracts\InvalidChannelOperation;
use FountainTrade\Channels\Http\Requests\CreateConnectionRequest;
use FountainTrade\Channels\Http\Requests\PairConnectionRequest;
use FountainTrade\Channels\Http\Requests\ReasonRequest;
use FountainTrade\Channels\Models\Connection;
use FountainTrade\Channels\Services\Connections;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

final readonly class ConnectionController
{
    private const array OUTCOMES = [
        'created' => 'channels::channels.connections.outcome.created',
        'paired' => 'channels::channels.connections.outcome.paired',
        'verified' => 'channels::channels.connections.outcome.verified',
        'activated' => 'channels::channels.connections.outcome.activated',
        'paused' => 'channels::channels.connections.outcome.paused',
        'resumed' => 'channels::channels.connections.outcome.resumed',
        'revoked' => 'channels::channels.connections.outcome.revoked',
    ];

    public function __construct(private Connections $connections, private ConnectorRegistry $registry) {}

    public function index(Request $request): InertiaResponse|JsonResponse
    {
        $payload = [
            'connections' => $this->connections->all()->map(fn (Connection $connection): array => $this->row($connection))->values()->all(),
            'can_manage' => Gate::allows(Connections::MANAGE),
        ];

        return $this->respond($request, 'channels/connections/Index', $payload);
    }

    public function create(Request $request): InertiaResponse|JsonResponse
    {
        Gate::authorize(Connections::MANAGE);

        return $this->respond($request, 'channels/connections/Create', ['connectors' => $this->connectors()]);
    }

    public function store(CreateConnectionRequest $request): RedirectResponse|JsonResponse
    {
        $connection = $this->connections->create(
            $request->string('connector')->toString(),
            $request->string('name')->toString(),
            $request->string('base_url')->toString(),
        );

        return $this->done($request, $connection, 'created', 201);
    }

    public function show(Request $request, int $connection): InertiaResponse|JsonResponse
    {
        $model = $this->connections->get($connection);

        return $this->respond($request, 'channels/connections/Show', [
            'connection' => $this->detail($model),
            'credential_fields' => $this->credentialFields($model->connector),
            'can_manage' => Gate::allows(Connections::MANAGE),
            'can_pause' => Gate::allows(Connections::SETTINGS),
            'pause_reasons' => Connections::PAUSE_REASONS,
            'revoke_reasons' => Connections::REVOKE_REASONS,
        ]);
    }

    public function pair(PairConnectionRequest $request, int $connection): RedirectResponse|JsonResponse
    {
        /** @var array<string, mixed> $credentials */
        $credentials = $request->input('credentials', []);

        return $this->done($request, $this->connections->pair($connection, $credentials), 'paired');
    }

    public function verify(Request $request, int $connection): RedirectResponse|JsonResponse
    {
        return $this->done($request, $this->connections->verify($connection), 'verified');
    }

    public function confirm(Request $request, int $connection): RedirectResponse|JsonResponse
    {
        return $this->done($request, $this->connections->confirm($connection), 'activated');
    }

    public function pause(ReasonRequest $request, int $connection): RedirectResponse|JsonResponse
    {
        return $this->done($request, $this->connections->pause($connection, $request->string('reason')->toString()), 'paused');
    }

    public function resume(Request $request, int $connection): RedirectResponse|JsonResponse
    {
        return $this->done($request, $this->connections->resume($connection), 'resumed');
    }

    public function revoke(ReasonRequest $request, int $connection): RedirectResponse|JsonResponse
    {
        return $this->done($request, $this->connections->revoke($connection, $request->string('reason')->toString()), 'revoked');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function respond(Request $request, string $component, array $payload): InertiaResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json($payload)->header('Cache-Control', 'no-store');
        }

        return Inertia::render($component, $payload);
    }

    private function done(Request $request, Connection $connection, string $outcome, int $status = 200): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson() && ! $request->inertia()) {
            return response()->json(['connection' => $this->row($connection)], $status)->header('Cache-Control', 'no-store');
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __(self::OUTCOMES[$outcome])]);

        return redirect()->route('channels.connections.show', $connection->id);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Connection $connection): array
    {
        $summary = $connection->toSummary();

        return [
            'id' => $summary->id,
            'connector' => $summary->connector,
            'name' => $summary->name,
            'status' => $summary->status->value,
            'mode' => $summary->mode->value,
            'base_url' => $summary->baseUrl,
            'store_name' => $summary->storeName,
            'store_currency' => $summary->storeCurrency,
            'fingerprint' => $summary->credentialsFingerprint,
            'last_verified_at' => $summary->lastVerifiedAt?->toIso8601String(),
            'paused_reason' => $summary->pausedReason,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(Connection $connection): array
    {
        $settings = $connection->settings ?? [];

        return $this->row($connection) + [
            'reported_url' => $connection->reported_url,
            'prices_include_tax' => $connection->prices_include_tax,
            'platform_version' => is_string($settings['platform_version'] ?? null) ? $settings['platform_version'] : null,
            'credentials_recorded_at' => $connection->credentials_recorded_at?->toIso8601String(),
            'has_credentials' => $connection->credentials_fingerprint !== null,
            'revoked_at' => $connection->revoked_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<array{key: string, credential_fields: list<string>}>
     */
    private function connectors(): array
    {
        return array_map(fn (string $key): array => ['key' => $key, 'credential_fields' => $this->credentialFields($key)], $this->registry->keys());
    }

    /**
     * @return list<string>
     */
    private function credentialFields(string $connector): array
    {
        try {
            return $this->registry->get($connector)->capabilities()->credentialFields;
        } catch (InvalidChannelOperation) {
            return [];
        }
    }
}
