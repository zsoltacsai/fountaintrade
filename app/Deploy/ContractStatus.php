<?php

declare(strict_types=1);

namespace App\Deploy;

enum ContractStatus: string
{
    case Due = 'due';
    case Deferred = 'deferred';
    case Refused = 'refused';
}
