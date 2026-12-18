<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Prices;

use Carbon\CarbonImmutable;
use FountainTrade\Billing\Events\PriceVersionActivated;
use FountainTrade\Billing\Events\PriceVersionDiscarded;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Core\Contracts\Features\FeatureContext;
use FountainTrade\Core\Contracts\Features\FeatureFlags;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\DatabaseManager;

final readonly class PriceVersionActivator
{
    public const string FLAG = 'billing.price-activation';

    public function __construct(
        private DatabaseManager $database,
        private Dispatcher $events,
        private FeatureFlags $features,
        private PriceVersionDiff $diff,
    ) {}

    public function enabled(): bool
    {
        return $this->features->active(self::FLAG, FeatureContext::platform());
    }

    /**
     * @throws InvalidPriceVersion
     */
    public function activate(int $version, int $actorId, string $reason): void
    {
        $this->assertEnabled();

        $result = $this->database->transaction(function () use ($version): array {
            $open = Price::query()
                ->whereIn('status', [Price::STATUS_ACTIVE, Price::STATUS_DRAFT])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $target = $open->where('status', Price::STATUS_DRAFT)->where('price_version', $version);
            $active = $open->where('status', Price::STATUS_ACTIVE);

            if ($target->isEmpty()) {
                throw InvalidPriceVersion::because(
                    Price::query()->where('price_version', $version)->exists() ? InvalidPriceVersion::NOT_DRAFT : InvalidPriceVersion::NOT_FOUND,
                );
            }

            $previous = $active->isEmpty() ? null : (int) $active->max('price_version');

            if ($previous !== null && $version <= $previous) {
                throw InvalidPriceVersion::because(InvalidPriceVersion::NOT_NEWER);
            }

            $comparison = $this->diff->compare($active, $target);

            if ($comparison['missing'] > 0) {
                throw InvalidPriceVersion::because(InvalidPriceVersion::INCOMPLETE);
            }

            $now = CarbonImmutable::now();

            if ($active->isNotEmpty()) {
                Price::query()->whereIn('id', $active->modelKeys())->update(['status' => Price::STATUS_RETIRED, 'valid_until' => $now]);
            }

            Price::query()->whereIn('id', $target->modelKeys())->update(['status' => Price::STATUS_ACTIVE, 'valid_from' => $now, 'valid_until' => null]);

            return ['previous' => $previous, 'changed' => count($comparison['changed']), 'added' => $comparison['added']];
        });

        $this->events->dispatch(new PriceVersionActivated(
            priceVersion: $version,
            previousVersion: $result['previous'],
            changedRows: $result['changed'],
            addedRows: $result['added'],
            actorId: $actorId,
            reason: $reason,
            occurredAt: CarbonImmutable::now(),
        ));
    }

    /**
     * @throws InvalidPriceVersion
     */
    public function discard(int $version, int $actorId, string $reason): void
    {
        $this->assertEnabled();

        $this->database->transaction(function () use ($version): void {
            $rows = Price::query()
                ->where('price_version', $version)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($rows->isEmpty()) {
                throw InvalidPriceVersion::because(InvalidPriceVersion::NOT_FOUND);
            }

            if ($rows->contains(static fn (Price $row): bool => $row->status !== Price::STATUS_DRAFT)) {
                throw InvalidPriceVersion::because(InvalidPriceVersion::NOT_DRAFT);
            }

            Price::query()->whereIn('id', $rows->modelKeys())->update(['status' => Price::STATUS_DISCARDED]);
        });

        $this->events->dispatch(new PriceVersionDiscarded(
            priceVersion: $version,
            actorId: $actorId,
            reason: $reason,
            occurredAt: CarbonImmutable::now(),
        ));
    }

    private function assertEnabled(): void
    {
        if (! $this->enabled()) {
            throw InvalidPriceVersion::because(InvalidPriceVersion::DISABLED);
        }
    }
}
