<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Prices;

use FountainTrade\Billing\Contracts\BillingCycle;
use FountainTrade\Billing\Models\Price;
use FountainTrade\Core\Contracts\Entitlements\PlanRepository;
use FountainTrade\Core\Contracts\Money\Money;
use Illuminate\Support\Facades\DB;

final readonly class InitialPriceSeeder
{
    public const int FIRST_VERSION = 1;

    private const int YEARLY_MONTHS = 10;

    public function __construct(private PlanRepository $plans, private PriceList $priceList) {}

    public function seed(): int
    {
        if (Price::query()->exists()) {
            return 0;
        }

        $rows = $this->rows();

        foreach ($rows as $row) {
            Price::query()->create([
                ...$row,
                'price_version' => self::FIRST_VERSION,
                'valid_from' => now(),
                'status' => Price::STATUS_ACTIVE,
            ]);
        }

        return count($rows);
    }

    public function seedDraftVersionForChangedPrices(): ?int
    {
        $activeVersion = $this->priceList->activeVersion();

        if ($activeVersion === null || Price::query()->where('status', Price::STATUS_DRAFT)->exists()) {
            return null;
        }

        $rows = $this->rows();
        $active = $this->priceList->version($activeVersion);

        $changed = array_filter($rows, static fn (array $row): bool => $active->amount(
            $row['item_type'],
            $row['item_slug'],
            $row['currency'],
            BillingCycle::from($row['cycle']),
        )?->minorAmount() !== $row['amount_minor']);

        if ($changed === []) {
            return null;
        }

        $version = $this->priceList->latestVersion() + 1;

        DB::transaction(static function () use ($rows, $version): void {
            foreach ($rows as $row) {
                Price::query()->create([...$row, 'price_version' => $version, 'status' => Price::STATUS_DRAFT]);
            }
        });

        return $version;
    }

    /**
     * @return list<array{item_type: string, item_slug: string, currency: string, cycle: string, amount_minor: int}>
     */
    private function rows(): array
    {
        $rows = [];

        foreach ($this->plans->all() as $plan) {
            array_push($rows, ...$this->rowsFor(Price::TYPE_PLAN, $plan->slug, $plan->prices));
        }

        foreach ($this->plans->allAddons() as $addon) {
            array_push($rows, ...$this->rowsFor(Price::TYPE_ADDON, $addon->slug, $addon->prices));
        }

        return $rows;
    }

    /**
     * @param  array<string, Money>  $monthlyPrices
     * @return list<array{item_type: string, item_slug: string, currency: string, cycle: string, amount_minor: int}>
     */
    private function rowsFor(string $itemType, string $slug, array $monthlyPrices): array
    {
        $rows = [];

        foreach ($monthlyPrices as $currency => $monthly) {
            foreach ([
                BillingCycle::Monthly->value => $monthly->minorAmount(),
                BillingCycle::Yearly->value => $monthly->minorAmount() * self::YEARLY_MONTHS,
            ] as $cycle => $minor) {
                $rows[] = [
                    'item_type' => $itemType,
                    'item_slug' => $slug,
                    'currency' => $currency,
                    'cycle' => $cycle,
                    'amount_minor' => $minor,
                ];
            }
        }

        return $rows;
    }
}
