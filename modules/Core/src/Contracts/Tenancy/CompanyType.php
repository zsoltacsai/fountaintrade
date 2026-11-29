<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Tenancy;

enum CompanyType: string
{
    case SoleProprietor = 'sole_proprietor';
    case Company = 'company';
    case Other = 'other';
}
