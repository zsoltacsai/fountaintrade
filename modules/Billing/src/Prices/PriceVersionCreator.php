<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Prices;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Events\PriceVersionCreated;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Core\Contracts\Money\Money;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Throwable;

final readonly class PriceVersionCreator
{
    public function __construct(
        private PriceList $prices,
        private DatabaseManager $database,
        private Dispatcher $events,
    ) {}

    /**
     * @param  array<string, array<string, array<string, string>>>  $matrix  item key (type:slug) => currency => cycle => major amount
     */
    public function createDraft(array $matrix, int $actorId, string $reason): int
    {
        $version = retry(3, fn (): int => $this->database->transaction(function () use ($matrix): int {
            $version = $this->prices->latestVersion() + 1;

            foreach ($matrix as $itemKey => $currencies) {
                [$itemType, $slug] = explode(':', $itemKey, 2);

                foreach ($currencies as $currency => $cycles) {
                    foreach ($cycles as $cycle => $major) {
                        Price::query()->create([
                            'item_type' => $itemType,
                            'item_slug' => $slug,
                            'currency' => $currency,
                            'cycle' => BillingCycle::from($cycle)->value,
                            'price_version' => $version,
                            'amount_minor' => Money::ofMajor($major, $currency)->minorAmount(),
                            'status' => Price::STATUS_DRAFT,
                        ]);
                    }
                }
            }

            return $version;
        }), 0, static fn (Throwable $exception): bool => $exception instanceof UniqueConstraintViolationException);

        $this->events->dispatch(new PriceVersionCreated(
            priceVersion: $version,
            itemCount: count($matrix),
            actorId: $actorId,
            reason: $reason,
            occurredAt: CarbonImmutable::now(),
        ));

        return $version;
    }
}
