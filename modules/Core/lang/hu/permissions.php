<?php

declare(strict_types=1);

return [
    'groups' => [
        'core' => 'Munkaterület',
        'catalog' => 'Katalógus',
        'customers' => 'Vevők',
        'pos' => 'Kassza',
        'cash-management' => 'Pénztár',
        'invoicing' => 'Számlázás',
        'purchasing' => 'Beszerzés',
        'manufacturing' => 'Gyártás',
        'channels' => 'Csatornák',
        'reports' => 'Riportok',
        'inventory' => 'Készlet',
        'import' => 'Import',
        'billing' => 'Előfizetés',
        'ai' => 'AI-asszisztens',
    ],
    'labels' => [
        'core' => [
            'members' => [
                'view' => 'Tagok és szerepköreik megtekintése',
                'manage' => 'Tagok szerepkörének módosítása és tagok eltávolítása',
            ],
            'invitations' => [
                'manage' => 'Meghívók küldése és visszavonása',
            ],
            'roles' => [
                'view' => 'Szerepkörök és jogosultságaik megtekintése',
                'manage' => 'Egyedi szerepkörök létrehozása, szerkesztése és törlése',
            ],
            'audit' => [
                'view' => 'A tevékenységnapló megtekintése',
            ],
            'privacy' => [
                'manage' => 'Az érintetti kérelmek, valamint a munkaterület adatainak exportja és törlése',
            ],
            'settings' => [
                'view' => 'A munkaterület beállításainak megtekintése',
                'manage' => 'A munkaterület beállításainak módosítása',
            ],
        ],
        'catalog' => [
            'products' => [
                'view' => 'Termékek és kategóriák megtekintése',
                'manage' => 'Termékek és kategóriák létrehozása, szerkesztése és törlése',
            ],
        ],
        'customers' => [
            'view' => 'Vevők megtekintése',
            'manage' => 'Vevők létrehozása, szerkesztése és törlése',
        ],
        'pos' => [
            'sales' => [
                'view' => 'Eladások és a kasszaoldal megtekintése',
                'sell' => 'Eladás rögzítése a kasszán',
                'manual-line' => 'Kézi tétel felvétele az eladásra',
                'approve-manual-line' => 'Kézi tétel felvétele, ha a munkaterület jóváhagyáshoz köti',
            ],
            'returns' => [
                'manage' => 'Visszárú és sztornó rögzítése',
            ],
            'closings' => [
                'view' => 'Napi zárási riportok megtekintése',
                'manage' => 'Napi zárás létrehozása és lezárása',
            ],
            'settings' => [
                'manage' => 'A kassza beállításainak módosítása',
            ],
            'devices' => [
                'manage' => 'Offline eszközök párosítása és szinkron-ütközések kezelése',
            ],
        ],
        'cash-management' => [
            'view' => 'Pénztárak és pénzmozgások megtekintése',
            'manage' => 'Kasszák nyitása és zárása, pénzmozgások rögzítése',
            'registers' => [
                'manage' => 'Pénztárak létrehozása',
            ],
            'close' => [
                'approve-difference' => 'Kassza zárása eltéréssel írásos indoklás nélkül',
            ],
        ],
        'invoicing' => [
            'invoices' => [
                'view' => 'Számlák megtekintése',
                'manage' => 'Piszkozat-számlák létrehozása, szerkesztése és törlése',
                'issue' => 'Számla kiállítása, módosító és sztornó bizonylat kiállítása',
                'send' => 'Kiállított számla elküldése a vevőnek e-mailben',
            ],
            'tax-reporting' => [
                'view' => 'Az adóhatósági beküldés állapotának és üzeneteinek megtekintése',
            ],
            'own' => [
                'manage' => 'A saját számlázó aktiválása és beállítása',
            ],
            'nav-credentials' => [
                'manage' => 'Az adóhatósági műszaki felhasználó kulcsainak kezelése',
            ],
            'incoming-invoices' => [
                'view' => 'Az adóhatóságtól letöltött, a bérlőnek kiállított számlák megtekintése',
                'sync' => 'A bejövő számlák letöltésének indítása az adóhatóságtól',
            ],
        ],
        'purchasing' => [
            'view' => 'Beszállítók és áruátvételek megtekintése',
            'manage' => 'Beszállítók kezelése és áruátvétel rögzítése',
            'receipts' => [
                'reverse' => 'Áruátvétel sztornózása indokkal',
            ],
            'orders' => [
                'close' => 'Részben beérkezett beszerzési rendelés lezárása hiánnyal',
            ],
        ],
        'channels' => [
            'connections' => [
                'view' => 'Kapcsolatok és állapotuk megtekintése',
                'manage' => 'Kapcsolatok létrehozása, párosítása, újrapárosítása és visszavonása, titokrotáció, élesítés',
            ],
            'settings' => [
                'manage' => 'Telephelyek, biztonsági tartalék, igazságforrás és importálandó rendelésállapotok beállítása, kapcsolat szüneteltetése',
            ],
            'links' => [
                'manage' => 'Termékek összerendelése és kizárása, a párosító varázsló futtatása',
            ],
            'sync' => [
                'view' => 'A szinkron-monitor, a futások és a hibás tételek megtekintése',
                'manage' => 'Hibás tételek újrapróbálása, kézi szinkron és egyeztetés indítása',
            ],
            'orders' => [
                'view' => 'Webshop-rendelések megtekintése és exportja',
                'approve' => 'Webshop-rendelések jóváhagyása és elutasítása',
                'documents' => 'Jóváhagyott rendelés vevőjének összekötése a vevőtörzzsel és számlapiszkozat készítése',
            ],
        ],
        'manufacturing' => [
            'boms' => [
                'view' => 'Anyagjegyzékek megtekintése',
                'manage' => 'Anyagjegyzékek létrehozása, szerkesztése, aktiválása és archiválása',
            ],
            'orders' => [
                'view' => 'Gyártási rendelések, készrejelentések, hiánylista és riportok megtekintése',
                'manage' => 'Gyártási rendelés létrehozása, kiadása, megszakítása, lezárása, készrejelentés visszavonása és összeszerelés',
                'complete' => 'Készrejelentés rögzítése gyártási rendelésre',
            ],
            'costs' => [
                'view' => 'Költség- és önköltségadatok megtekintése',
            ],
            'settings' => [
                'manage' => 'A gyártási beállítások módosítása',
            ],
        ],
        'reports' => [
            'view' => 'Riportok megtekintése',
            'export' => 'Riportok exportálása CSV-be',
        ],
        'inventory' => [
            'locations' => [
                'view' => 'Telephelyek megtekintése',
                'manage' => 'Telephelyek létrehozása, szerkesztése és törlése',
            ],
            'stock' => [
                'view' => 'Készletszintek és készletmozgások megtekintése',
                'manage' => 'Készletmozgás és korrekció rögzítése',
            ],
        ],
        'ai' => [
            'assistant' => [
                'use' => 'A beépített AI-asszisztens használata',
            ],
            'tokens' => [
                'manage' => 'Saját hozzáférési tokenek létrehozása és visszavonása',
            ],
            'actions' => [
                'approve' => 'Az asszisztens által javasolt műveletek jóváhagyása vagy elutasítása',
            ],
            'usage' => [
                'view' => 'Az AI használatának, költségének és az eszközhívás-naplónak a megtekintése',
            ],
            'settings' => [
                'manage' => 'Az engedélyezett hatókörök és eszközök beállítása, más tagok tokenjeinek visszavonása',
            ],
        ],
        'billing' => [
            'subscription' => [
                'view' => 'A munkaterület előfizetésének megtekintése',
                'manage' => 'Kód beváltása és az előfizetés kezelése',
            ],
        ],
        'import' => [
            'view' => 'Importfuttatások és állapotuk megtekintése',
            'run' => 'Fájlok feltöltése, oszlopok hozzárendelése, előnézet, importok indítása és megszakítása, hibajelentés letöltése',
            'undo' => 'Befejezett import visszavonása a visszavonási határidőn belül',
        ],
    ],
];
