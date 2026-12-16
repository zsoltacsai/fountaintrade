<?php

declare(strict_types=1);

return [
    'nav' => 'Riportok',
    'title' => 'Riportok',
    'description' => 'Csak olvasható eladási, beszerzési, számlázási és készletriportok.',
    'period' => [
        'from' => 'Ettől',
        'to' => 'Eddig',
        'apply' => 'Alkalmaz',
        'default_note' => 'Az alapértelmezett időszak az aktuális hónap.',
    ],
    'summary' => [
        'sales' => 'Eladások',
        'purchases' => 'Beszerzések',
        'invoices' => 'Kiállított számlák',
        'invoices_storno' => 'Ebből külön: sztornó számlák',
    ],
    'labels' => [
        'other_currencies' => 'Más pénznemű bizonylatok (darab), az összegben nincsenek benne: :list',
        'count' => 'Darab',
        'net' => 'Nettó',
        'vat' => 'ÁFA',
        'gross' => 'Bruttó',
        'returns' => 'Visszáru (bruttó)',
        'turnover' => 'Nettó forgalom (bruttó)',
        'quantity' => 'Mennyiség',
        'date' => 'Dátum',
        'supplier' => 'Beszállító',
        'received_at' => 'Átvétel',
        'location' => 'Telephely',
        'sku' => 'Cikkszám',
        'product' => 'Termék',
        'receipt' => 'Bizonylat',
    ],
    'sales' => [
        'daily_title' => 'Napi eladások',
        'top_title' => 'Legjobban fogyó termékek',
        'empty' => 'Az időszakban nincs eladás.',
    ],
    'purchases' => [
        'title' => 'Áruátvételek',
        'empty' => 'Az időszakban nincs áruátvétel.',
    ],
    'stock' => [
        'title' => 'Készleten lévő mennyiség',
        'empty' => 'Nincs készleten lévő mennyiség.',
    ],
    'export' => [
        'title' => 'CSV-export',
        'sales' => 'Eladások exportja',
        'purchases' => 'Beszerzések exportja',
        'stock' => 'Készlet exportja',
    ],
    'help' => [
        'nav' => 'Riportok súgó',
        'title' => 'Riportok súgó',
        'intro' => 'A riportok oldal a kiválasztott időszak csak olvasható számait és az aktuális készletet mutatja. Az összegek a munkaterület pénznemében vannak.',
        'sales' => 'A napi eladások és a tíz legjobban fogyó termék a kasszából jön, a kézi és a katalógus-tételekkel együtt. Az eladási összegek a visszáru levonása előtti bruttó eladást mutatják; a visszárut a visszavétel napján külön oszlop mutatja, a nettó forgalom a kettő különbsége, a napi zárással egyezően.',
        'purchases' => 'Az áruátvételek a beszerzésből jönnek; a beszállító neve a bizonylaton tárolt pillanatkép.',
        'invoices' => 'A kiállított számlák a kiállításuk napja szerint számolódnak és összegződnek; a piszkozatok és a még el nem fogadott számlák nem. A sztornó számlák külön sorban, negatív összeggel szerepelnek, és nem módosítják a kiállított számlák összegét.',
        'stock' => 'A készlet a telephelyenkénti és termékenkénti aktuális mennyiséget listázza.',
        'export' => 'A CSV-fájlok pontosvesszős elválasztót és UTF-8 kódolást használnak, így a táblázatkezelőben tisztán nyílnak meg.',
        'permissions' => 'A Tulajdonos, a Vezető és a Könyvelő nyithatja meg és exportálhatja a riportokat.',
    ],
    'errors' => [
        'invalid_period' => 'Az időszak érvénytelen: a kezdet nem lehet későbbi a végénél, és legfeljebb 366 nap lehet.',
    ],
];
