<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

enum ConsentModel: string
{
    case OptIn = 'opt_in';
    case OptOut = 'opt_out';
}
