<?php

declare(strict_types=1);

return [
    'nav' => 'Termékek',
    'title' => 'Termékek',
    'description' => 'A munkaterület termékkatalógusa.',
    'created' => ':name termék létrehozva.',
    'updated' => ':name termék módosítva.',
    'deleted' => ':name termék törölve.',
    'empty' => 'Még nincs termék. Add hozzá az elsőt fent.',
    'inactive' => 'Inaktív',
    'form' => [
        'sku' => 'Cikkszám',
        'sku_placeholder' => 'pl. KAV-500',
        'name' => 'Név',
        'name_placeholder' => 'Termék neve',
        'type' => 'Terméktípus',
        'type_help' => 'Az alapanyagot beszerezzük, a félkész terméket előállítjuk és más termékben használjuk, a készterméket eladjuk.',
        'description' => 'Leírás',
        'description_placeholder' => 'Opcionális megjegyzés a termékről',
        'active' => 'Aktív',
        'active_help' => 'Csak az aktív termékek jelennek meg az eladásban és a készletlistákban.',
        'create' => 'Termék hozzáadása',
        'update' => 'Módosítások mentése',
        'cancel' => 'Mégse',
        'edit' => 'Szerkesztés',
        'delete' => 'Törlés',
    ],
    'delete_confirm' => 'Biztosan törlöd a(z) :name terméket?',
    'types' => [
        'raw_material' => 'Alapanyag',
        'semi_finished' => 'Félkész termék',
        'finished_good' => 'Késztermék',
    ],
];
