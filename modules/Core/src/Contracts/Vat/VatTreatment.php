<?php

declare(strict_types=1);

namespace FountainTrade\Core\Contracts\Vat;

enum VatTreatment: string
{
    case Standard = 'standard';
    case Reduced = 'reduced';
    case ZeroRated = 'zero_rated';
    case SubjectExempt = 'subject_exempt';
    case ActivityExempt = 'activity_exempt';
    case NotApplicable = 'not_applicable';
    case Unclassified = 'unclassified';
}
