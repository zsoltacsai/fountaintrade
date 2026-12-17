<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingHu\Tests\Concerns;

use App\Models\User;
use FountainTrade\Core\Contracts\Authorization\SystemRole;
use FountainTrade\Core\Contracts\Features\FeatureScope;
use FountainTrade\InvoicingHu\ExchangeRates\ExchangeRateSettings;
use Illuminate\Support\Facades\DB;

trait PreparesForeignCurrency
{
    use PreparesNavKeys;

    /**
     * @return array{0: int, 1: User}
     */
    protected function foreignTenant(bool $flag = true, SystemRole $role = SystemRole::Owner): array
    {
        [$tenantId, $user] = $this->navTenant(flag: false, role: $role);

        if ($flag) {
            $this->enableFeature(ExchangeRateSettings::FLAG, FeatureScope::tenant($tenantId));
        }

        return [$tenantId, $user];
    }

    protected function declareBasis(int $tenantId, string $basis, ?string $notifiedOn = '2026-01-15'): void
    {
        DB::table('invoicinghu_exchange_rate_settings')->updateOrInsert(['tenant_id' => $tenantId], [
            'basis' => $basis,
            'notified_on' => $basis === 'manual' ? null : $notifiedOn,
            'declared_by' => null,
            'declared_at' => '2026-01-20 10:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function seedRates(): void
    {
        $rows = [
            ['mnb', 'EUR', '2026-12-11', '368.31000000'],
            ['mnb', 'EUR', '2026-12-14', '368.13000000'],
            ['mnb', 'EUR', '2026-12-15', '368.08000000'],
            ['mnb', 'USD', '2026-12-14', '342.00000000'],
            ['ecb', 'HUF', '2026-12-14', '365.68000000'],
            ['ecb', 'USD', '2026-12-14', '1.07110000'],
            ['ecb', 'HUF', '2026-12-11', '366.00000000'],
        ];

        foreach ($rows as [$source, $currency, $date, $rate]) {
            DB::table('invoicinghu_exchange_rates')->insert([
                'source' => $source,
                'currency' => $currency,
                'rate_date' => $date,
                'rate' => $rate,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
