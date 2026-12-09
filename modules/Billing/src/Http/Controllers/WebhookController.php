<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Http\Controllers;

use FountainTrade\Billing\Payments\WebhookOutcome;
use FountainTrade\Billing\Payments\WebhookReceiver;
use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class WebhookController
{
    public function __construct(
        private WebhookReceiver $receiver,
        private ConfigRepository $config,
    ) {}

    public function __invoke(Request $request, string $provider): JsonResponse
    {
        $limit = $this->config->get('billing.webhook_max_bytes', 1048576);
        $body = $request->getContent();

        if (strlen($body) > (is_int($limit) ? $limit : 1048576)) {
            return new JsonResponse(['message' => 'Payload too large.'], 413);
        }

        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $headers[strtolower((string) $name)] = (string) ($values[0] ?? '');
        }

        return match ($this->receiver->receive($provider, $body, $headers)) {
            WebhookOutcome::UnknownProvider => new JsonResponse(['message' => 'Not found.'], 404),
            WebhookOutcome::Rejected => new JsonResponse(['message' => 'Invalid request.'], 400),
            WebhookOutcome::Accepted, WebhookOutcome::Duplicate => new JsonResponse(['received' => true]),
        };
    }
}
