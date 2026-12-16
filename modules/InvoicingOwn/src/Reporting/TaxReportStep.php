<?php

declare(strict_types=1);

namespace FountainTrade\InvoicingOwn\Reporting;

enum TaxReportStep
{
    case Submit;
    case Check;
    case Recover;
}
