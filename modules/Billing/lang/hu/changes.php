<?php

declare(strict_types=1);

return [
    'manage' => [
        'title' => 'Előfizetés kezelése',
        'change_plan' => 'Csomagváltás',
        'portal' => 'Fizetési mód és számlák',
    ],
    'upgrade' => [
        'notice' => 'A magasabb csomagra váltás azonnal életbe lép; a folyó időszak hátralévő részének különbözetét a fizetési szolgáltató azonnal terheli. Az alacsonyabb csomagra váltás még nem érhető el.',
        'submit' => 'Váltás erre a csomagra',
    ],
    'price_change' => [
        'title' => 'Árváltozás :date naptól',
        'description' => 'A csomagod ára :date naptól :old helyett :new lesz, az akkor kezdődő számlázási időszaktól. Addig semmi nem változik. Ezen időpont előtt bármikor, díjmentesen lemondhatod az előfizetést.',
    ],
    'cancellation' => [
        'start' => 'Előfizetés lemondása',
        'confirm' => 'Az előfizetésed a kifizetett időszak végéig aktív marad, utána a munkaterületed csak olvasható lesz. Automatikus visszatérítés nincs. Addig visszavonhatod a lemondást.',
        'confirm_submit' => 'Igen, lemondom az időszak végére',
        'keep' => 'Megtartom az előfizetést',
        'scheduled_title' => 'Lemondás ütemezve',
        'scheduled_description' => 'Az előfizetésed :date napon szűnik meg. Addig minden működik.',
        'scheduled_no_date' => 'Az előfizetésed a folyó időszak végén szűnik meg. Addig minden működik.',
        'withdraw' => 'Lemondás visszavonása',
    ],
    'errors' => [
        'unavailable' => 'Ez a módosítás jelenleg nem érhető el.',
        'price_unavailable' => 'Erre a választásra nem számítható végösszeg.',
        'downgrade_unavailable' => 'Az alacsonyabb csomagra vagy rövidebb számlázási ciklusra váltás még nem érhető el. Ha szükséged van rá, fordulj az ügyfélszolgálathoz.',
        'no_change' => 'Már ezen a csomagon és számlázási cikluson vagy.',
        'payment_due' => 'Lejárt tartozás van. Rendezd, mielőtt csomagot váltasz.',
        'not_cancelable' => 'Ez az előfizetés itt nem mondható le.',
        'nothing_scheduled' => 'Nincs ütemezett lemondás.',
        'provider_error' => 'A fizetési szolgáltató nem tudta feldolgozni a kérést. Próbáld meg később újra.',
        'payment_action_required' => 'A csomagváltás nem ment végbe, mert a kártyád nem terhelhető további megerősítés nélkül (például 3-D Secure), vagy elutasították. Frissítsd vagy cseréld le a kártyád a „Fizetési mód és számlák” oldalon, vagy fordulj az ügyfélszolgálathoz, majd próbáld újra.',
        'cancellation_pending' => 'Az időszak végére lemondás van ütemezve. A csomagváltás előtt vond vissza a lemondást.',
    ],
];
