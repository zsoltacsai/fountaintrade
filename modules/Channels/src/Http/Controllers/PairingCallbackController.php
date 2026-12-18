<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Controllers;

use FountainTrade\Channels\Services\PairingLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class PairingCallbackController
{
    public const int MAX_BODY_BYTES = 4096;

    public function __construct(private PairingLinks $links) {}

    public function __invoke(Request $request): JsonResponse
    {
        if ((int) $request->headers->get('Content-Length', '0') > self::MAX_BODY_BYTES || strlen($request->getContent()) > self::MAX_BODY_BYTES) {
            return new JsonResponse(['message' => 'Payload too large.'], 413);
        }

        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload)) {
            return new JsonResponse(['message' => 'Not found.'], 404);
        }

        return $this->links->redeem($payload['user_id'] ?? null, $payload)
            ? new JsonResponse(['received' => true])
            : new JsonResponse(['message' => 'Not found.'], 404);
    }
}
