<?php

declare(strict_types=1);

return [
    'nav' => 'Gyártás',
    'title' => 'Gyártás',
    'description' => 'Anyagjegyzékek, gyártási rendelések és összeszerelés.',
    'overview' => [
        'mode' => 'Munkamód',
        'settings_link' => 'Gyártási beállítások',
        'help_link' => 'Gyártási súgó',
        'coming' => 'Az anyagjegyzékek és a gyártási rendelések a következő kiadásokban érkeznek, és akkor jelennek meg itt, amikor a munkaterületen bekapcsolják őket.',
    ],
    'settings' => [
        'title' => 'Gyártási beállítások',
        'description' => 'Hogyan működik a gyártás ebben a munkaterületben.',
        'saved' => 'A gyártási beállítások mentve.',
        'mode' => 'Munkamód',
        'modes' => [
            'simple' => 'Egyszerű összeszerelés',
            'full' => 'Valódi gyártás',
        ],
        'default_location' => 'Alapértelmezett telephely',
        'no_location' => 'Nincs alapértelmezett telephely',
        'over_completion' => 'Túlgyártási tűrés (bázispont)',
        'labor_rate' => 'Munkadíj óránként (a pénznem legkisebb egysége)',
        'overhead_rate' => 'Rezsidíj óránként (a pénznem legkisebb egysége)',
        'rate_hint' => 'Egész szám a pénznem legkisebb egységében, például forintban. A készrejelentés becsült költségéhez kell.',
        'over_completion_hint' => 'Mennyivel haladhatja meg a készrejelentés a tervezett mennyiséget. 100 bázispont 1%. Az alapérték, a 0, nem enged túlgyártást.',
        'allow_negative_stock' => 'A készrejelentés az alkatrészkészletet nulla alá viheti',
        'allow_negative_stock_hint' => 'Alapból kikapcsolt. Bekapcsolva a hiányos alkatrészű készrejelentés negatívba könyveli a készletet az elutasítás helyett.',
        'save' => 'Beállítások mentése',
        'errors' => [
            'location' => 'Válassz aktív telephelyet.',
        ],
    ],
    'help' => [
        'title' => 'Gyártási súgó',
        'intro' => 'A gyártás az összetevőkből késztermékot állít elő: az összetevők készlete csökken, a késztermék készlete nő, egy lépésben.',
        'modes' => 'Az egyszerű összeszerelés egyűrlapos folyamat azoknak, akik raktári alkatrészekből raknak össze termékeket. A valódi gyártás állapotokkal rendelkező gyártási rendeléseket, hiánylistát, később műveleteket és minőségellenőrzést ad. A mód váltása nem töröl adatot.',
        'settings' => 'A beállításokat, vagyis a munkamódot, az alapértelmezett telephelyet és a túlgyártási tűrést (alapból 0) csak a tulajdonos módosíthatja.',
        'reports' => 'A riportok a készrejelentéseket, a kihozatalt és selejtet, a komponens-fogyást, a nyitott rendeléseket, a költségeket (költségjogosultsággal és bekapcsolt költségszámítással) és a tételkövetést mutatják; mindegyik exportálható CSV-ben. A költségek becsültek, a katalógusárakból számolódnak.',
        'permissions' => 'A vezetők olvashatják és kezelhetik az anyagjegyzékeket és a gyártási rendeléseket. A könyvelők a rendeléseket és a költségadatokat olvashatják.',
    ],
];
