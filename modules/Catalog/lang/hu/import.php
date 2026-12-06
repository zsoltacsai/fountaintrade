<?php

declare(strict_types=1);

return [
    'target' => 'Termékek',
    'fields' => [
        'sku' => 'Cikkszám',
        'name' => 'Név',
        'type' => 'Terméktípus',
        'category' => 'Kategória',
        'description' => 'Leírás',
        'active' => 'Aktív',
    ],
    'options' => [
        'default_type' => 'Terméktípus, ha a fájlban nincs',
        'default_type_help' => 'Csak az új termékekre vonatkozik; a meglévő termék megtartja a típusát, ha a fájlban nincs típus oszlop.',
    ],
    'issues' => [
        'unknown_category' => 'A kategória nem létezik. Hozd létre előbb, vagy javítsd a nevet.',
        'limit_exceeded' => 'A jelenlegi csomag termékkorlátját túllépné.',
    ],
];
