<?php

declare(strict_types=1);

namespace FountainTrade\Channels\Services;

final readonly class OutboundStatus
{
    /**
     * @param  list<DeviationRow>  $deviations
     */
    public function __construct(
        public OutboundSettingsData $settings,
        public array $deviations,
        public int $deviationTotal,
        public int $pending,
        public int $failed,
    ) {}
}
