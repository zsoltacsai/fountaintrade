<?php

declare(strict_types=1);

return [
    'trial_started' => [
        'title' => 'Elindult a 30 napos próbaidőszak',
        'body' => 'A Business csomagot :date napjáig használhatod. Válassz csomagot addig, hogy megmaradjon a teljes hozzáférés.',
    ],
    'trial_ending' => [
        'title' => 'Hamarosan véget ér a próbaidőszak',
        'body' => 'A próbaidőszak :date napján ér véget. A számlázás oldalon válassz csomagot, hogy tovább dolgozhass.',
    ],
    'trial_expired' => [
        'title' => 'Véget ért a próbaidőszak',
        'body' => 'A munkaterület mostantól csak olvasható. A számlázás oldalon válassz csomagot a teljes hozzáférés visszaállításához.',
    ],
    'comped_ending' => [
        'title' => 'Hamarosan lejár az ingyenes csomag',
        'body' => 'Az ingyenes csomag :date napján jár le (legfeljebb :days nap múlva).',
    ],
    'comped_expired' => [
        'title' => 'Lejárt az ingyenes csomag',
        'body' => 'A munkaterület mostantól csak olvasható. Írj nekünk, vagy válassz csomagot a teljes hozzáférés visszaállításához.',
    ],
    'grace_started' => [
        'title' => 'Nem sikerült a fizetés',
        'body' => ':date napjáig megmarad a teljes hozzáférés. Frissítsd a fizetést, hogy a munkaterület ne váljon csak olvashatóvá.',
    ],
    'grace_reminder' => [
        'title' => 'A fizetés még hiányzik',
        'body' => 'A munkaterület :date napján csak olvashatóvá válik, ha addig nem érkezik meg a fizetés.',
    ],
    'grace_expired' => [
        'title' => 'A munkaterület csak olvasható',
        'body' => 'Lejárt a türelmi idő. Egyenlítsd ki a nyitott összeget a teljes hozzáférés visszaállításához.',
    ],
    'suspended' => [
        'title' => 'A munkaterület csak olvasható',
        'body' => 'Az előfizetést felfüggesztettük. Az adataidat továbbra is olvashatod és exportálhatod.',
    ],
    'reactivated' => [
        'title' => 'Visszaállt a teljes hozzáférés',
        'body' => 'Az előfizetés ismét aktív, a munkaterület teljes mértékben használható.',
    ],
    'payment_recovered' => [
        'title' => 'Megérkezett a fizetés',
        'body' => 'Köszönjük, az előfizetés ismét aktív.',
    ],
    'price_change' => [
        'title' => 'Árváltozás :date naptól',
        'body' => 'A(z) :plan csomag ára :date naptól :old helyett :new lesz, az akkor kezdődő számlázási időszaktól. Addig semmi nem változik. Ha nem kívánod az új áron folytatni, az előfizetést :date előtt bármikor, díjmentesen lemondhatod a Számlázás oldalon.',
    ],
    'mail' => [
        'action' => 'Számlázás megnyitása',
    ],
];
