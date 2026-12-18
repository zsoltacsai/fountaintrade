<?php

declare(strict_types=1);

return [
    'stuck' => [
        'title' => 'Tax reporting is stuck',
        'body' => 'Invoice :document has not been reported for :hours hours. Check the NAV key settings and the invoicing page.',
    ],
    'blocking' => [
        'title' => 'New invoices are blocked',
        'body' => 'Invoice :document has not been reported for :hours hours because of a problem on our or your side, so new invoices cannot be issued until the reporting is settled. Credit notes and corrections can still be issued.',
    ],
    'urgent' => [
        'title' => 'Urgent: the 48 hour reporting limit is near',
        'body' => 'Invoice :document has not been reported for :hours hours. Before the 48th hour you must report the malfunction to the tax authority and record the data manually.',
    ],
    'manual' => [
        'title' => 'The data must be reported manually',
        'body' => 'The tax authority rejected the report of invoice :document and it has not been fixed for :days working days. You must report the data manually until the error is fixed.',
    ],
    'waiting' => [
        'title' => 'A report is waiting for a rejected one',
        'body' => 'The report of invoice :document cannot be sent because the report it corrects was rejected :days working days ago. Resubmit the rejected report after fixing the cause, or report the data manually.',
    ],
    'mail' => [
        'action' => 'Open invoicing',
    ],
];
