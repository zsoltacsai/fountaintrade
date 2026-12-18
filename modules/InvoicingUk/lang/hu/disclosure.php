<?php

declare(strict_types=1);

return [
    'performs' => [
        'document' => 'A számlát PDF-bizonylatként, folyamatos sorszámmal készíti el.',
        'mandatory_fields' => 'Kiállítás előtt ellenőrzi, hogy az eladó, a vevő, a dátumok, a tételek és az áfasorok ki vannak töltve, és hogy áfa felszámításakor van áfa-azonosító (VAT-szám).',
        'tenant_vat_rates' => 'Soronként azt az áfa-megnevezést és mértéket nyomtatja, amelyet megadsz, és mértékenként összesíti az áfát.',
    ],
    'does_not_perform' => [
        'reporting' => 'Nem küld bejelentést a HMRC-nek, és nem végez Making Tax Digital beküldést.',
        'tax_calculation' => 'Nem állapítja meg, hogy terheli-e áfa az ügyletet, milyen mértékben, és hogy kötelező-e áfa-regisztrációd; a mértéket te adod meg.',
        'tax_obligations' => 'Az adókötelezettségek megállapítása és teljesítése, az áfabevallásokat is beleértve, a te felelősséged.',
    ],
    'notices' => [
        'confirmation_pending' => 'Ez a profil üzleti konvención alapul, brit adótanácsadó vagy jogász még nem erősítette meg. Éles számlák előtt erősíttesd meg a kötelező áfás számlatartalmat és szövegeket.',
    ],
];
