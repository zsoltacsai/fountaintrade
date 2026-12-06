<?php

declare(strict_types=1);

return [
    'nav' => 'Előfizetés',
    'status' => [
        'active' => 'Aktív',
        'canceled' => 'Lemondva',
        'none' => 'Nincs előfizetés',
    ],
    'mode' => [
        'comped' => 'Ingyenes hozzárendelés',
    ],
    'overview' => [
        'title' => 'Előfizetés',
        'description' => 'A munkaterületed csomagja.',
        'none_title' => 'Még nincs előfizetés',
        'none_description' => 'A munkaterületnek nincs előfizetése. Az induláshoz vedd fel velünk a kapcsolatot.',
        'plan' => 'Csomag',
        'status' => 'Állapot',
        'mode' => 'Számlázás',
        'comped_until' => 'Ingyenes eddig',
        'canceled_at' => 'Lemondva ekkor',
    ],
    'admin' => [
        'nav' => 'Előfizetések',
        'title' => 'Előfizetések',
        'description' => 'A csomag-hozzárendelések és az összes munkaterület előfizetési állapota.',
        'subscription' => 'Előfizetés',
        'reason' => 'Indoklás (az audit naplóba kerül)',
        'columns' => [
            'subscription' => 'Előfizetés',
            'plan' => 'Csomag',
            'comped_until' => 'Ingyenes eddig',
            'entitlement' => 'Jogosultság',
        ],
        'drift' => [
            'badge' => 'Eltérés',
            'title' => 'Jogosultság-ellenőrzés',
            'none' => 'A munkaterület jogosultsága egyezik az előfizetéssel.',
            'description' => 'A munkaterület jogosultsága eltér attól, amit az előfizetés megkövetel. A hozzárendelés újbóli mentése helyreállítja az egyezést.',
            'expected' => 'Várt',
            'actual' => 'Jelenlegi',
        ],
        'grant' => [
            'title' => 'Ingyenes csomag hozzárendelése',
            'plan' => 'Csomag',
            'until' => 'Érvényes eddig (nem kötelező)',
            'submit' => 'Csomag hozzárendelése',
        ],
        'cancel' => [
            'title' => 'Előfizetés lemondása',
            'description' => 'Az előfizetés azonnal megszűnik. A munkaterület a csomagját megtartja, amíg a csak olvasható mód be nem kerül.',
            'submit' => 'Előfizetés lemondása',
        ],
        'timeline' => [
            'title' => 'Előzmények',
            'granted' => 'Csomag hozzárendelve',
            'canceled' => 'Előfizetés lemondva',
            'empty' => 'Még nincs rögzített esemény.',
        ],
        'errors' => [
            'invalid_transition' => 'Ez a módosítás az előfizetés jelenlegi állapotában nem lehetséges.',
            'unknown_plan' => 'Ez a csomag nem található.',
        ],
    ],
];
