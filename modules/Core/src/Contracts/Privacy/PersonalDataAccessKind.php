<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

enum PersonalDataAccessKind: string
{
    case Viewed = 'viewed';
    case Listed = 'listed';
    case Exported = 'exported';
}
