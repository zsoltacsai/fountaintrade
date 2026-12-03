<?php

declare(strict_types=1);

return [
    'nav' => 'NAV eNyugta',
    'title' => 'NAV eNyugta nyugtaadat-szolgáltatás',
    'description' => 'A magyarországi munkaterület gépi, napi összesített nyugtaadat-szolgáltatásának előkészítése.',
    'sandbox_title' => 'Tesztkörnyezet kapcsolata',
    'sandbox_description' => 'Ez a próba kizárólag hitelesítési tokent kér. Nyugtaadatot nem küld be.',
    'credentials' => 'NAV technikai hozzáférés beállítása',
    'test_connection' => 'eNyugta sandbox kapcsolat ellenőrzése',
    'configured' => 'A NAV technikai hozzáférés be van állítva.',
    'not_configured' => 'Előbb állítsd be a NAV technikai felhasználót.',
    'connection_success' => 'Az eNyugta sandbox elfogadta a technikai hozzáférést.',
    'connection_failed' => 'Az eNyugta sandbox kapcsolat vagy hitelesítés nem sikerült. A válasz részletei nem jelennek meg.',
    'scope_note' => 'A beküldés napi összesítő adatot használ. A nyugta- és módosító bizonylatok adatainak előnézete és küldése külön fejlesztési lépés.',
    'preview_title' => 'Napi összesítő előnézete',
    'preview_description' => 'A kassza eladásainak és visszárúinak napi, ÁFA-mérték szerinti összegei.',
    'date' => 'Nap',
    'sales_count' => 'Eladási bizonylatok',
    'modifications_count' => 'Visszáru bizonylatok',
    'sales' => 'Eladások',
    'modifications' => 'Visszáruk',
    'vat_rate' => 'ÁFA-mérték',
    'total' => 'Összesen',
    'not_ready_title' => 'NAV-beküldés még nem engedélyezett',
    'preview_disclaimer' => 'Ez belső előnézet, nem NAV-beküldési adatcsomag. Az ÁFA-mérték nem helyettesíti a NAV kategóriakódot; az azonosítók és módosító bizonylatok NAV-megfeleltetése még hiányzik.',
    'preview_unavailable' => 'Az előnézet csak forintban vezetett napi forgalomhoz érhető el. Devizás forgalomhoz árfolyam- és átszámítási szabály szükséges.',
    'blockers' => [
        'receipt_serial_mapping' => 'A POS bizonylatszámait össze kell kapcsolni a NAV által elvárt nyugtasorszámokkal.',
        'nav_vat_category_mapping' => 'A NAV ÁFA-kategória kódjait le kell kérni és bérlői adatok alapján hozzárendelni.',
        'modifying_document_serials' => 'A visszáruhoz tartozó módosító bizonylatok NAV-sorszáma hiányzik.',
        'issuing_software_registration' => 'Az adatszolgáltató szoftvert regisztrálni kell a NAV-nál.',
    ],
];
