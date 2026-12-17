<?php

declare(strict_types=1);

namespace FountainTrade\Core\Mail;

use FountainTrade\Core\Contracts\Mail\MailDeliveryEvents;
use FountainTrade\Core\Contracts\Mail\MailDeliveryStatus;
use FountainTrade\Core\Contracts\Mail\MailProviderEvent;
use FountainTrade\Core\Contracts\Mail\MailSuppressions;
use FountainTrade\Core\Events\MailDeliveryStatusChanged;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

final readonly class MailDeliveryRecorder implements MailDeliveryEvents, MailSuppressions
{
    public function __construct(private Dispatcher $events) {}

    public function record(MailProviderEvent $event): bool
    {
        $hashes = array_values(array_unique(array_map($this->addressHash(...), $event->recipients)));

        try {
            DB::transaction(function () use ($event, $hashes): void {
                DB::table('core_mail_events')->insert([
                    'provider_event_id' => $event->providerEventId,
                    'provider_message_id' => $event->providerMessageId,
                    'reference' => $event->reference,
                    'status' => $event->status->value,
                    'occurred_at' => $event->occurredAt,
                    'created_at' => now(),
                ]);

                if ($this->suppresses($event)) {
                    foreach ($hashes as $hash) {
                        DB::table('core_mail_suppressions')->insertOrIgnore([
                            'address_hash' => $hash,
                            'reason' => $event->status->value,
                            'provider_event_id' => $event->providerEventId,
                            'created_at' => now(),
                        ]);
                    }
                }
            });
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        $this->events->dispatch(new MailDeliveryStatusChanged(
            $event->providerEventId,
            $event->providerMessageId,
            $event->reference,
            $event->status,
            $hashes,
            $event->permanent,
            $event->detail,
            $event->occurredAt,
        ));

        return true;
    }

    public function isSuppressed(#[SensitiveParameter] string $address): bool
    {
        return DB::table('core_mail_suppressions')->where('address_hash', $this->addressHash($address))->exists();
    }

    public function addressHash(#[SensitiveParameter] string $address): string
    {
        return hash('sha256', mb_strtolower(trim($address)));
    }

    private function suppresses(MailProviderEvent $event): bool
    {
        return match ($event->status) {
            MailDeliveryStatus::Bounced => $event->permanent,
            MailDeliveryStatus::Complained, MailDeliveryStatus::Suppressed => true,
            default => false,
        };
    }
}
