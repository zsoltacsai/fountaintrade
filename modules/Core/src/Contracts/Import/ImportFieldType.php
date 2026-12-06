<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Import;

enum ImportFieldType: string
{
    case Text = 'text';
    case Integer = 'integer';
    case Decimal = 'decimal';
    case Boolean = 'boolean';
    case Date = 'date';
    case Enum = 'enum';
    case Email = 'email';
    case CountryCode = 'country_code';
}
