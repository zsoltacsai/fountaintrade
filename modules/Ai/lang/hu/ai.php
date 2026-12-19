<?php

declare(strict_types=1);

return [
    'nav' => 'AI-javaslatok',
    'actions' => [
        'title' => 'AI műveletjavaslatok',
        'description' => 'Az asszisztens csak javasolhat változtatást. Addig nem történik semmi, amíg itt el nem fogadod.',
        'pending' => 'Döntésedre vár',
        'recent' => 'Korábbi döntések',
        'empty' => 'Nincs döntésedre váró javaslat.',
        'recent_empty' => 'Nincs korábbi javaslat.',
        'proposed_at' => 'Javasolva',
        'expires_at' => 'Lejár',
        'decided_at' => 'Döntés ideje',
        'approve' => 'Jóváhagyom',
        'reject' => 'Elutasítom',
        'confirm_approve' => 'Jóváhagyod a változtatást? Azonnal érvénybe lép.',
        'confirm_reject' => 'Elutasítod a javaslatot?',
        'preview_note' => 'Az előnézetet a szerver számolja a tárolt paraméterekből.',
        'types' => [
            'stock_adjustment' => 'Készletkorrekció',
        ],
        'fields' => [
            'product_name' => 'Termék',
            'product_sku' => 'Cikkszám',
            'location_name' => 'Raktárhely',
            'current_quantity' => 'Jelenlegi készlet',
            'change' => 'Változás',
            'resulting_quantity' => 'Készlet a változtatás után',
        ],
        'status' => [
            'pending' => 'Függőben',
            'executed' => 'Jóváhagyva és végrehajtva',
            'rejected' => 'Elutasítva',
            'expired' => 'Lejárt',
            'failed' => 'Nem hajtható végre',
        ],
        'errors' => [
            'failed' => 'A javaslatot nem sikerült feldolgozni.',
            'not_found' => 'Ez a javaslat nem létezik, vagy nem a tiéd.',
            'not_pending' => 'Erről a javaslatról már döntöttél.',
            'expired' => 'A javaslat lejárt. Kérj egy újat.',
            'feature_disabled' => 'A műveletjavaslatok nincsenek bekapcsolva.',
            'module_not_entitled' => 'A csomagod nem tartalmazza ezt a műveletet.',
            'permission_denied' => 'Már nincs meg a művelethez szükséges jogosultságod.',
            'stock_insufficient' => 'A készlet megváltozott, és a korrekció negatívba vinné. Semmi nem változott.',
            'location_inactive' => 'A raktárhely már nem aktív. Semmi nem változott.',
            'product_missing' => 'A termék már nem létezik. Semmi nem változott.',
            'movement_invalid' => 'A készletmozgás nem érvényes. Semmi nem változott.',
            'state_changed' => 'Az adatok a javaslat óta megváltoztak. Semmi nem változott.',
            'unknown_action' => 'Ez a javaslattípus nem támogatott.',
        ],
    ],
    'notifications' => [
        'proposal_created' => [
            'title' => 'Az asszisztens változtatást javasolt',
            'body' => 'Egy javaslat a jóváhagyásodra vár. Amíg nem döntesz, semmi nem változik.',
        ],
    ],
];
