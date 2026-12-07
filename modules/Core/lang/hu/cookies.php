<?php

declare(strict_types=1);

return [
    'table' => [
        'name' => 'Süti',
        'category' => 'Kategória',
        'purpose' => 'Cél',
        'provider' => 'Szolgáltató',
        'lifetime' => 'Élettartam',
    ],
    'categories' => [
        'necessary' => 'Feltétlenül szükséges',
        'analytics' => 'Elemzés',
        'marketing' => 'Marketing',
    ],
    'providers' => [
        'first_party' => 'Vendolum (első fél)',
    ],
    'purposes' => [
        'session' => 'A bejelentkezett munkamenet azonosítója.',
        'xsrf' => 'A kérések hamisítás elleni védelme.',
        'visitor' => 'A sütibeállítás-nyilatkozat azonosítója, a hozzájárulás igazolásához.',
        'consent' => 'A látogató sütibeállításának megjegyzése (melyik kategóriát engedélyezte).',
        'appearance' => 'A kért megjelenési mód (világos, sötét vagy rendszer) megjegyzése.',
        'sidebar' => 'Az oldalsó menü kért állapotának (nyitott vagy zárt) megjegyzése.',
    ],
    'lifetimes' => [
        'session' => 'Munkamenet',
        'year' => '1 év',
        'week' => '7 nap',
    ],
];
