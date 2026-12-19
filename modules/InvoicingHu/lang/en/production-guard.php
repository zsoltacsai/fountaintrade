<?php

declare(strict_types=1);

return [
    'open_work' => ':count open production NAV transaction(s) or report(s) exist. Turning the production switch off would send them to the test host, which does not fulfil the reporting duty. Wait until they are finished.',
    'user_scope' => 'The production NAV flag only applies at platform or tenant level; a per-user override is not allowed.',
];
