<?php

declare(strict_types=1);

namespace FountainTrade\Invoicing\Contracts\Country;

enum CountryAssurance: string
{
    case TaxAuthorityReporting = 'tax_authority_reporting';
    case DocumentOnly = 'document_only';
}
