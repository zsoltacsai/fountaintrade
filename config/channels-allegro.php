<?php

declare(strict_types=1);

return [
    'environment' => env('ALLEGRO_ENVIRONMENT', 'production'),
    'client_id' => env('ALLEGRO_CLIENT_ID'),
    'client_secret' => env('ALLEGRO_CLIENT_SECRET'),
    'user_agent' => env('ALLEGRO_USER_AGENT'),
    'offer_creation' => (bool) env('ALLEGRO_OFFER_CREATION', false),
];
