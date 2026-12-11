<?php

declare(strict_types=1);

namespace FountainTrade\Billing\Invoices;

enum TaxTreatment: string
{
    case Domestic = 'domestic';
    case Aam = 'aam';
    case ReverseCharge = 'reverse_charge';
    case EuReview = 'eu_review';
    case OutOfScope = 'out_of_scope';
}
