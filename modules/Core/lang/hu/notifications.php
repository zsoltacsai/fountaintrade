<?php

declare(strict_types=1);

return [
    'welcome' => [
        'title' => 'Üdv a Vendolumban',
        'body' => 'A(z) :tenant munkaterület elkészült, és te vagy a tulajdonosa.',
    ],
    'lifecycle' => [
        'export_ready' => [
            'title' => 'Elkészült a munkaterület exportja',
            'body' => ':days napig töltheted le a Munkaterület adatai oldalról.',
        ],
        'deletion_scheduled' => [
            'title' => 'A munkaterület törlése be van ütemezve',
            'body' => 'A munkaterület személyes adatai ekkor törlődnek: :date. A tulajdonos addig visszavonhatja.',
        ],
        'deletion_cancelled' => [
            'title' => 'A munkaterület törlését visszavonták',
            'body' => 'A munkaterület ütemezett törlése vissza lett vonva.',
        ],
    ],
    'privacy_deadline' => [
        'due_soon' => [
            'title' => 'Hamarosan lejár egy érintetti kérelem határideje',
            'body' => 'A(z) :type kérelmet ekkorra kell megválaszolni: :date. Az Adatvédelmi kérelmek oldalon kezelheted.',
        ],
        'overdue' => [
            'title' => 'Lejárt egy érintetti kérelem határideje',
            'body' => 'A(z) :type kérelem határideje lejárt: :date. Kezeld minél előbb.',
        ],
    ],
    'title' => 'Értesítések',
    'description' => 'A munkaterülethez tartozó értesítéseid. Csak te látod őket.',
    'bell' => [
        'label' => 'Értesítések',
        'label_unread' => 'Értesítések, olvasatlan: :count',
    ],
    'filters' => [
        'all' => 'Összes',
        'unread' => 'Olvasatlan',
    ],
    'unread_count' => 'Olvasatlan: :count',
    'unread_badge' => 'Új',
    'mark_read' => 'Megjelölés olvasottként',
    'mark_all_read' => 'Mind olvasott',
    'open' => 'Megnyitás',
    'empty' => [
        'title' => 'Nincs értesítés',
        'description' => 'Ha történik valami, ami neked szól, itt fogod látni.',
    ],
    'empty_unread' => [
        'title' => 'Nincs olvasatlan értesítés',
        'description' => 'Mindent elolvastál.',
    ],
    'pagination' => [
        'page' => ':page. oldal',
        'previous' => 'Újabbak',
        'next' => 'Régebbiek',
    ],
];
