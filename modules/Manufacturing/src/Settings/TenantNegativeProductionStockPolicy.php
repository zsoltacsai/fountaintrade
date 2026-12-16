<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Settings;

use FountainTrade\Inventory\Contracts\NegativeProductionStockPolicy;
use FountainTrade\Manufacturing\Orders\ProductionOrderWriter;
use FountainTrade\Manufacturing\Support\ModuleGate;

final readonly class TenantNegativeProductionStockPolicy implements NegativeProductionStockPolicy
{
    public function __construct(private SettingsStore $settings, private ModuleGate $gate) {}

    public function allowed(): bool
    {
        return $this->gate->enabled(ProductionOrderWriter::FLAG) && $this->settings->current()->allowNegativeStock;
    }
}
