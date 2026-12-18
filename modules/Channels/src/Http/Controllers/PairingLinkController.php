<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Controllers;

use FountainTrade\Channels\Services\PairingLinks;
use Illuminate\Http\JsonResponse;

final readonly class PairingLinkController
{
    public function __construct(private PairingLinks $links) {}

    public function __invoke(int $connection): JsonResponse
    {
        $link = $this->links->issue($connection);

        return response()->json([
            'authorize_url' => $link->url,
            'expires_at' => $link->expiresAt->toIso8601String(),
        ])->header('Cache-Control', 'no-store');
    }
}
