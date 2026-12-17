<?php

declare(strict_types=1);

namespace FountainTrade\Core\Mail;

use FountainTrade\Core\Contracts\Mail\MailDeliveryEvents;
use FountainTrade\Core\Contracts\Mail\MailDeliveryStatus;
use FountainTrade\Core\Contracts\Mail\MailEventOutcome;
use FountainTrade\Core\Contracts\Mail\MailProviderEvent;
use FountainTrade\Core\Contracts\Mail\MailSuppressions;
use FountainTrade\Core\Events\MailDeliveryStatusChanged;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

final readonly class MailDeliveryRecorder implements MailDeliveryEvents, MailSuppressions
{
    public function __construct(private Dispatcher $events, private MailAddressHasher $hasher) {}

    public function record(MailProviderEvent $event): MailEventOutcome
    {
        $hashes = array_values(array_unique(array_map($this->addressHash(...), $event->recipients)));

        try {
            $outcome = DB::transaction(function () use ($event, $hashes): MailEventOutcome {
                $highest = $this->highestRank($event->providerMessageId);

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

                return $event->status->rank() > $highest ? MailEventOutcome::Applied : MailEventOutcome::Stale;
            });
        } catch (UniqueConstraintViolationException) {
            return MailEventOutcome::Duplicate;
        }

        if ($outcome === MailEventOutcome::Applied) {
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
        }

        return $outcome;
    }

    public function isSuppressed(#[SensitiveParameter] string $address): bool
    {
        return DB::table('core_mail_suppressions')->whereIn('address_hash', $this->hasher->allHashes($address))->exists();
    }

    public function addressHash(#[SensitiveParameter] string $address): string
    {
        return $this->hasher->hash($address);
    }

    private function highestRank(string $providerMessageId): int
    {
        $ranks = DB::table('core_mail_events')
            ->where('provider_message_id', $providerMessageId)
            ->pluck('status')
            ->map(static fn (mixed $status): int => MailDeliveryStatus::tryFrom((string) $status)?->rank() ?? 0)
            ->all();

        return $ranks === [] ? 0 : max($ranks);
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
