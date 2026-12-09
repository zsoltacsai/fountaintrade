<?php

declare(strict_types=1);

return [
    'admin' => [
        'title' => 'Fizetések',
        'description' => 'A fizetési szolgáltató állapota, a webhook-napló és a szolgáltatói állapot összevetése a helyi előfizetésekkel.',
        'nav' => 'Fizetések',
        'back' => 'Vissza az előfizetésekhez',
        'provider' => 'Szolgáltató',
        'mode' => 'Mód',
        'mode_test' => 'Teszt mód: valódi fizetés nem történik.',
        'mode_live' => 'Éles mód',
        'unavailable' => 'A beállított fizetési szolgáltató ebben a környezetben nem érhető el.',
        'secret_missing' => 'Nincs webhook-titok beállítva: minden beérkező webhookot elutasítunk.',
        'checkout_off' => 'A billing.checkout kapcsoló ki van kapcsolva: a webhook végpont 404-et ad.',
        'counts' => 'Webhook-események',
        'status' => [
            'received' => 'Beérkezett',
            'processed' => 'Feldolgozva',
            'ignored' => 'Figyelmen kívül hagyva',
            'failed' => 'Sikertelen',
        ],
        'all' => 'Mind',
        'log' => 'Webhook-napló',
        'empty' => 'Még nincs webhook-esemény.',
        'column_received' => 'Beérkezett',
        'column_type' => 'Típus',
        'column_status' => 'Állapot',
        'column_attempts' => 'Próbálkozás',
        'column_code' => 'Kód',
        'column_action' => 'Művelet',
        'reason' => 'Indoklás (kötelező)',
        'reprocess' => 'Újrafeldolgozás',
        'drift' => 'A szolgáltatói és a helyi állapot eltér',
        'drift_none' => 'Az utolsó összevetés nem talált eltérést.',
        'drift_tenant' => 'Munkaterület',
        'drift_provider' => 'Szolgáltatói állapot',
        'drift_code' => 'Eltérés',
        'drift_checked' => 'Ellenőrizve',
        'drift_note' => 'Az eltéréseket csak jelezzük, automatikusan nem javítjuk.',
    ],
];
