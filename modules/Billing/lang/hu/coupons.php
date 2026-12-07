<?php

declare(strict_types=1);

return [
    'redeem' => [
        'title' => 'Kód beváltása',
        'description' => 'Ha kaptál meghívó- vagy Barát kódot, itt válthatod be. A kód egyszer használható.',
        'label' => 'Kód',
        'placeholder' => 'ABCD-EFGH-JKMN-PQRS',
        'submit' => 'Beváltás',
    ],
    'errors' => [
        'rejected' => 'Ez a kód nem váltható be.',
    ],
    'admin' => [
        'title' => 'Kuponok és Barát kódok',
        'description' => 'Csomagot adó kódok létrehozása és visszavonása. A kód nyers alakja csak a létrehozás után látszik, egyszer.',
        'nav' => 'Kuponok',
        'back' => 'Vissza az előfizetésekhez',
        'friend' => [
            'title' => 'Barát regisztráció engedélyezve',
            'description' => 'Kikapcsolva az új kódok beváltása nem működik; aki már megkapta a csomagot, megtartja.',
            'on' => 'Bekapcsolva',
            'off' => 'Kikapcsolva',
            'enable' => 'Bekapcsolás',
            'disable' => 'Kikapcsolás',
        ],
        'columns' => [
            'name' => 'Név',
            'plan' => 'Csomag',
            'issued_to' => 'Kinek',
            'codes' => 'Kódok (beváltva / összes)',
            'expires' => 'Beváltható eddig',
            'status' => 'Állapot',
        ],
        'status' => [
            'active' => 'Aktív',
            'inactive' => 'Visszavonva',
        ],
        'code_status' => [
            'available' => 'Elérhető',
            'redeemed' => 'Beváltva',
            'revoked' => 'Visszavonva',
        ],
        'new' => [
            'title' => 'Új kuponcsomag',
            'name' => 'Megnevezés',
            'plan' => 'Csomag',
            'months' => 'Ingyenes hónapok (üres: határozatlan)',
            'expires_at' => 'Beváltható eddig (nem kötelező)',
            'issued_to' => 'Kinek adjuk (nem kötelező)',
            'countries' => 'Országkódok, vesszővel (nem kötelező)',
            'count' => 'Kódok száma',
            'reason' => 'Indoklás (az audit naplóba kerül)',
            'submit' => 'Kódok létrehozása',
        ],
        'show' => [
            'codes' => 'Kódok',
            'hint' => 'Utolsó 4 karakter',
            'tenant' => 'Munkaterület',
            'redeemed_at' => 'Beváltva ekkor',
            'revoke' => 'Visszavonás',
            'deactivate' => 'Kupon visszavonása',
            'reason' => 'Indoklás',
            'unlimited' => 'határozatlan',
            'months' => ':months hónap',
            'empty' => 'Még nincs kupon.',
        ],
        'created' => [
            'title' => 'Az új kódok',
            'warning' => 'Ezek a kódok csak most láthatók. Mentsd el őket; később csak az utolsó 4 karakterük érhető el.',
            'download' => 'Letöltés CSV-ben',
        ],
    ],
];
