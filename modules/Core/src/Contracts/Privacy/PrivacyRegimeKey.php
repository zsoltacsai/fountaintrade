<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

enum PrivacyRegimeKey: string
{
    case Eu = 'eu';
    case Uk = 'uk';
    case Us = 'us';
    case Other = 'other';
}
