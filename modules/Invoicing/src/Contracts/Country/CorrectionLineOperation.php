<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

enum CorrectionLineOperation: string
{
    case Create = 'create';
    case Modify = 'modify';
}
