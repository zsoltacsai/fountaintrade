<?php

declare(strict_types=1);

namespace FountainTrade\Manufacturing\Settings;

enum ManufacturingMode: string
{
    case Simple = 'simple';
    case Full = 'full';

    public function label(): string
    {
        return match ($this) {
            self::Simple => __('manufacturing::manufacturing.settings.modes.simple'),
            self::Full => __('manufacturing::manufacturing.settings.modes.full'),
        };
    }
}
