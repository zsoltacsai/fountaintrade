<?php

declare(strict_types=1);

return [
    'stuck' => [
        'title' => 'Elakadt az adatszolgáltatás',
        'body' => 'A(z) :document számla beküldése :hours órája elakadt. Nézd meg a NAV-kulcsok beállítását és a számlázási oldalt.',
    ],
    'blocking' => [
        'title' => 'Az új számlák kiállítása le van tiltva',
        'body' => 'A(z) :document számla beküldése :hours órája elakadt a mi vagy a te oldaladon, ezért új számla nem állítható ki, amíg a beküldés nem rendeződik. Sztornó és módosító számla továbbra is kiállítható.',
    ],
    'urgent' => [
        'title' => 'Sürgős: közel a 48 órás bejelentési határidő',
        'body' => 'A(z) :document számla beküldése :hours órája elakadt. A 48. óra előtt be kell jelentened az üzemzavart a NAV-nak, és az adatszolgáltatást kézzel kell rögzítened.',
    ],
    'manual' => [
        'title' => 'Az adatszolgáltatást kézzel kell teljesíteni',
        'body' => 'A(z) :document számla adatszolgáltatását a NAV elutasította, és :days munkanapja nem javították. Az adatszolgáltatást kézzel kell teljesítened a hiba elhárításáig.',
    ],
    'waiting' => [
        'title' => 'Egy jelentés elutasított jelentésre vár',
        'body' => 'A(z) :document számla jelentése nem küldhető el, mert az általa javított bizonylat jelentését :days munkanapja elutasították. A hiba javítása után küldd újra az elutasított jelentést, vagy add meg kézzel az adatokat.',
    ],
    'mail' => [
        'action' => 'Számlázás megnyitása',
    ],
];
