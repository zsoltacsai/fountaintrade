<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Mail\Resend\InvalidWebhookPayload;
use App\Mail\Resend\InvalidWebhookSignature;
use App\Mail\Resend\ResendEventMapper;
use App\Mail\Resend\ResendWebhookVerifier;
use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Mail\MailDeliveryEvents;
use FountainTrade\Core\Contracts\Mail\MailEventOutcome;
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
            $this->logger->warning('mail.webhook.rejected', ['reason' => $invalid->reason]);

            return response()->json(['status' => 'rejected'], 400);
        }

        $type = $this->mapper->type($body);

        if ($type === null) {
            $this->logger->warning('mail.webhook.malformed');

            return response()->json(['status' => 'malformed'], 400);
        }

        if (! $this->mapper->knows($type)) {
            $this->logger->info('mail.webhook.ignored', ['type' => preg_match('/^[a-z0-9._]{1,64}$/', $type) === 1 ? $type : 'invalid']);

            return response()->json(['status' => 'ignored']);
        }

        try {
            $event = $this->mapper->map((string) $id, $body, CarbonImmutable::now());
        } catch (InvalidWebhookPayload $invalid) {
            $this->logger->warning('mail.webhook.invalid_payload', ['type' => $type, 'reason' => $invalid->reason]);

            return response()->json(['status' => 'invalid_payload'], 422);
        }

        return response()->json(['status' => match ($this->events->record($event)) {
            MailEventOutcome::Applied => 'recorded',
            MailEventOutcome::Stale => 'stale',
            MailEventOutcome::Duplicate => 'duplicate',
        }]);
    }

    private function header(Request $request, string $name): ?string
    {
        $value = $request->header($name);

        return is_string($value) ? $value : null;
    }
}
