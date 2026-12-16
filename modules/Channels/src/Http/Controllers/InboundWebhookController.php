<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Http\Controllers;

use FountainTrade\Channels\Services\WebhookOutcome;
use FountainTrade\Channels\Services\WebhookReceiver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class InboundWebhookController
{
    public function __construct(private WebhookReceiver $receiver) {}

    public function __invoke(Request $request, string $webhookKey): JsonResponse
    {
        if ((int) $request->headers->get('Content-Length', '0') > WebhookReceiver::MAX_BODY_BYTES) {
            return new JsonResponse(['message' => 'Payload too large.'], 413);
        }

        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $headers[strtolower((string) $name)] = (string) ($values[0] ?? '');
        }

        $stream = $request->getContent(true);
        $body = is_resource($stream) ? (string) stream_get_contents($stream, WebhookReceiver::MAX_BODY_BYTES + 1) : '';

        return match ($this->receiver->receive($webhookKey, $body, $headers)) {
            WebhookOutcome::NotFound, WebhookOutcome::InvalidSignature => new JsonResponse(['message' => 'Not found.'], 404),
            WebhookOutcome::TooLarge => new JsonResponse(['message' => 'Payload too large.'], 413),
            WebhookOutcome::Ping, WebhookOutcome::Ignored, WebhookOutcome::Accepted, WebhookOutcome::Duplicate => new JsonResponse(['received' => true]),
        };
    }
}
