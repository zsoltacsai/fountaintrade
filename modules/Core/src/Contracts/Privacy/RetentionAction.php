<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

enum RetentionAction: string
{
    case Delete = 'delete';
    case Anonymize = 'anonymize';
}
