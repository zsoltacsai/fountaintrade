<?php

declare(strict_types=1);

namespace App\Mail\Resend;

use Carbon\CarbonImmutable;
use FountainTrade\Core\Contracts\Mail\MailDeliveryStatus;
use FountainTrade\Core\Contracts\Mail\MailProviderEvent;
use Throwable;

final readonly class ResendEventMapper
{
    private const array STATUSES = [
        'email.sent' => MailDeliveryStatus::Sent,
        'email.delivered' => MailDeliveryStatus::Delivered,
        'email.delivery_delayed' => MailDeliveryStatus::Delayed,
        'email.bounced' => MailDeliveryStatus::Bounced,
        'email.complained' => MailDeliveryStatus::Complained,
        'email.failed' => MailDeliveryStatus::Failed,
        'email.suppressed' => MailDeliveryStatus::Suppressed,
    ];

    public function type(string $body): ?string
    {
        $payload = json_decode($body, true);

        return is_array($payload) && is_string($payload['type'] ?? null) ? $payload['type'] : null;
    }

    public function knows(string $type): bool
    {
        return array_key_exists($type, self::STATUSES);
    }

    /**
     * @throws InvalidWebhookPayload
     */
    public function map(string $providerEventId, string $body, CarbonImmutable $receivedAt): MailProviderEvent
    {
        $payload = json_decode($body, true);

        if (! is_array($payload) || ! is_string($payload['type'] ?? null) || ! array_key_exists($payload['type'], self::STATUSES)) {
            throw InvalidWebhookPayload::because('unknown_type');
        }

        $status = self::STATUSES[$payload['type']];
        $data = $payload['data'] ?? null;

        if (! is_array($data)) {
            throw InvalidWebhookPayload::because('missing_data');
        }

        $messageId = $data['email_id'] ?? null;

        if (! is_string($messageId) || $messageId === '' || strlen($messageId) > 128 || strlen($providerEventId) > 128) {
            throw InvalidWebhookPayload::because('missing_email_id');
        }

        $bounce = is_array($data['bounce'] ?? null) ? $data['bounce'] : [];
        $bounceType = is_string($bounce['type'] ?? null) ? $bounce['type'] : null;
        $subType = is_string($bounce['subType'] ?? null) ? $bounce['subType'] : null;

        return new MailProviderEvent(
            $providerEventId,
            $messageId,
            $this->reference($data['tags'] ?? null),
            $status,
            $this->occurredAt($payload['created_at'] ?? null, $receivedAt),
            $this->recipients($data['to'] ?? null),
            $status === MailDeliveryStatus::Bounced && $bounceType === 'Permanent',
            $status === MailDeliveryStatus::Bounced && $bounceType !== null ? mb_substr(trim($bounceType.' '.$subType), 0, 64) : null,
        );
    }

    private function reference(mixed $tags): ?string
    {
        if (! is_array($tags)) {
            return null;
        }

        $value = null;

        if (is_string($tags['reference'] ?? null)) {
            $value = $tags['reference'];
        } else {
            foreach ($tags as $tag) {
                if (is_array($tag) && ($tag['name'] ?? null) === 'reference' && is_string($tag['value'] ?? null)) {
                    $value = $tag['value'];
                }
            }
        }

        return $value !== null && preg_match('/^[A-Za-z0-9_-]{1,128}$/', $value) === 1 ? $value : null;
    }

    private function occurredAt(mixed $value, CarbonImmutable $fallback): CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return $fallback;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return $fallback;
        }
    }

    /**
     * @return list<string>
     */
    private function recipients(mixed $to): array
    {
        if (is_string($to)) {
            $to = [$to];
        }

        if (! is_array($to)) {
            return [];
        }

        $recipients = [];

        foreach ($to as $address) {
            if (is_string($address) && $address !== '') {
                $recipients[] = preg_match('/<([^<>]+)>\s*$/', $address, $match) === 1 ? $match[1] : $address;
            }
        }

        return array_slice($recipients, 0, 50);
    }
}
