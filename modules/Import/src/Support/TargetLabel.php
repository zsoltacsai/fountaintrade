<?php

declare(strict_types=1);

namespace FountainTrade\Import\Support;

use FountainTrade\Core\Contracts\Import\ImportTarget;
use Illuminate\Support\Facades\Lang;

final class TargetLabel
{
    public static function of(ImportTarget $target): string
    {
        $specific = $target->module().'::import.targets.'.$target->key();

        return (string) __(Lang::has($specific) ? $specific : $target->module().'::import.target');
    }
}
