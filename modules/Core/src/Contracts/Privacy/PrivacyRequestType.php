<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Privacy;

enum PrivacyRequestType: string
{
    case Access = 'access';
    case Rectification = 'rectification';
    case Erasure = 'erasure';
    case Portability = 'portability';
    case Objection = 'objection';
}
