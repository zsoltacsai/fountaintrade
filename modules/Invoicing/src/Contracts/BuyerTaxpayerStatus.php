<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts;

enum BuyerTaxpayerStatus: string
{
    case DomesticTaxpayer = 'domestic_taxpayer';
    case Other = 'other';
    case PrivatePerson = 'private_person';
}
