<?php

declare(strict_types=1);

return [
    'run_errors' => [
        'missing_right' => 'The NAV technical user has no right to query incoming invoices. Ask for the query right on the NAV Online Számla site, then start the run again.',
        'credentials_rejected' => 'NAV rejected the technical user data. Check and verify the NAV keys again.',
        'unavailable' => 'NAV is temporarily unavailable. The fetch continues at the next run.',
        'too_many_pages' => 'The number of invoices in the period exceeded the safety limit, so the fetch stopped. Narrow the period.',
        'rejected' => 'NAV rejected the query. The error code is shown in the run details.',
    ],
    'errors' => [
        'credentials_missing' => 'There is no active NAV technical user for the selected environment. Enter and verify the NAV keys before fetching incoming invoices.',
        'environment_unavailable' => 'The selected NAV environment is not available on this platform at the moment, so no NAV request was made.',
        'sync_in_progress' => 'The incoming invoices are already being fetched. Wait for it to finish, then start a new run.',
        'range_invalid' => 'The given period is invalid: the start day cannot be after the end day and it can span at most 1100 days.',
    ],
];
