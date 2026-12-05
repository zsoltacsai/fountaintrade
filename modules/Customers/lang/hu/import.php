<?php

declare(strict_types=1);

return [
    'target' => 'Vevők',
    'fields' => [
        'name' => 'Név',
        'type' => 'Vevőtípus',
        'email' => 'E-mail',
        'phone' => 'Telefon',
        'tax_number' => 'Adószám',
        'country_code' => 'Ország',
        'postal_code' => 'Irányítószám',
        'city' => 'Város',
        'address_line' => 'Cím',
        'notes' => 'Megjegyzés',
        'active' => 'Aktív',
    ],
    'options' => [
        'default_type' => 'Vevőtípus, ha a fájlban nincs',
        'default_type_help' => 'Automatikus: adószám nélkül magánszemély, magyar adószámmal belföldi cég; minden más esetben a típus oszlop kell.',
        'fallback_key' => 'Adószám és e-mail nélküli sorok egyeztetése név és cím alapján',
        'fallback_key_help' => 'Alapból ki. Bekapcsolva a név, az irányítószám, a város és a cím együtt azonosítja a vevőt, a sorok figyelmeztetést kapnak.',
        'values' => [
            'auto' => 'Automatikus',
            'off' => 'Ki',
            'on' => 'Be',
        ],
    ],
    'issues' => [
        'type_required' => 'A vevőtípus nem következtethető ki. Rendelj hozzá típus oszlopot, vagy válassz alapértelmezett típust.',
        'fallback_key_used' => 'A sor egyeztetése név és cím alapján történt.',
    ],
];
