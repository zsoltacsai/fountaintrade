<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Mail\Resend\InvalidWebhookSignature;
use App\Mail\Resend\ResendEventMapper;
use App\Mail\Resend\ResendWebhookVerifier;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Mail\MailDeliveryEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Psr\Log\LoggerInterface;

final readonly class ResendWebhookController
{
    private const int MAX_BODY_BYTES = 262144;

    public function __construct(
        private ResendWebhookVerifier $verifier,
        private ResendEventMapper $mapper,
        private MailDeliveryEvents $events,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->verifier->configured()) {
            $this->logger->error('mail.webhook.not_configured');

            return response()->json(['status' => 'not_configured'], 503);
        }

        $body = $request->getContent();

        if (strlen($body) > self::MAX_BODY_BYTES) {
            return response()->json(['status' => 'too_large'], 413);
        }

        $id = $request->header('svix-id');

        try {
            $this->verifier->verify(
                $body,
                is_string($id) ? $id : null,
                $this->header($request, 'svix-timestamp'),
                $this->header($request, 'svix-signature'),
                now()->getTimestamp(),
            );
        } catch (InvalidWebhookSignature $invalid) {
            $this->logger->warning('mail.webhook.rejected', ['reason' => $invalid->getMessage()]);

            return response()->json(['status' => 'rejected'], 400);
        }

        $event = $this->mapper->map((string) $id, $body, CarbonImmutable::now());

        if ($event === null) {
            return $this->ignored($this->mapper->type($body));
        }

        return response()->json(['status' => $this->events->record($event) ? 'recorded' : 'duplicate']);
    }

    private function ignored(?string $type): JsonResponse
    {
        if ($type === null) {
            return response()->json(['status' => 'malformed'], 400);
        }

        $this->logger->info('mail.webhook.ignored', ['type' => preg_match('/^[a-z0-9._]{1,64}$/', $type) === 1 ? $type : 'invalid']);

        return response()->json(['status' => 'ignored']);
    }

    private function header(Request $request, string $name): ?string
    {
        $value = $request->header($name);

        return is_string($value) ? $value : null;
    }
}
