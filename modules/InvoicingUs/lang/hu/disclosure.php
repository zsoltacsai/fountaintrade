<?php

declare(strict_types=1);

return [
    'performs' => [
        'document' => 'A számlát PDF-bizonylatként, folyamatos sorszámmal készíti el.',
        'mandatory_fields' => 'Kiállítás előtt ellenőrzi, hogy az eladó, a vevő, a dátumok, a tételek és az adósorok ki vannak töltve.',
        'tenant_tax_rates' => 'Soronként azt az adónevet és mértéket nyomtatja, amelyet megadsz, és mértékenként összesíti az adót.',
    ],
    'does_not_perform' => [
        'reporting' => 'Egyetlen adóhatóságnak sem küld bejelentést.',
        'tax_calculation' => 'Nem állapítja meg, hogy terheli-e adó az ügyletet és milyen mértékben; a mértéket te adod meg.',
        'tax_obligations' => 'Az adókötelezettségek megállapítása és teljesítése a te felelősséged.',
    ],
    'notices' => [
        'confirmation_pending' => 'Ez a profil üzleti konvención alapul, amerikai adótanácsadó vagy jogász még nem erősítette meg. Éles számlák előtt erősíttesd meg a kötelező számlatartalmat és az adószövegeket.',
    ],
];
