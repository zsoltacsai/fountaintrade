<?php

declare(strict_types=1);

return [
    'errors' => [
        'unavailable' => 'A beállítás-varázsló nem érhető el.',
        'unknown_step' => 'Ez a beállítási lépés nem létezik.',
    ],
    'steps' => [
        'company' => [
            'title' => 'Cégadatok',
            'description' => 'Kit keressünk, és mi legyen a dokumentumok alapértelmezett fizetési módja. Ezeket később a munkaterület beállításaiban módosíthatod.',
        ],
        'region' => [
            'title' => 'Ország és időzóna',
            'description' => 'Az ország, amellyel az új címek indulnak, és a munkaterület időzónája. Mindkettőt később is átállíthatod a beállításokban.',
        ],
    ],
    'page' => [
        'title' => 'Első beállítások',
        'description' => 'Néhány lépésben beállítjuk a munkaterületet. Bármelyik lépést kihagyhatod, és később a beállításokban is elvégezheted.',
        'progress' => ':done / :total lépés kész',
        'steps_label' => 'Beállítási lépések',
        'saved' => 'A lépést elmentettük.',
        'dismissed' => 'A beállítás-varázslót bezártuk. A beállításokban később is megtalálod, amit itt kihagytál.',
        'next' => 'Tovább',
        'skip' => 'Kihagyom',
        'save' => 'Mentés',
        'save_next' => 'Mentés és tovább',
        'open_settings' => 'Megnyitás a beállításokban',
        'read_only' => 'Ezt a lépést a jogosultságaiddal nem tudod módosítani, kérd meg a munkaterület tulajdonosát.',
        'external_step' => 'Ezt a lépést a beállítások oldalon tudod elvégezni.',
        'dismiss' => 'Bezárom a varázslót',
        'status' => [
            'pending' => 'Hátravan',
            'completed' => 'Kész',
            'skipped' => 'Kihagyva',
        ],
        'done' => [
            'title' => 'Minden lépéssel megvagy',
            'description' => 'A beállításokat bármikor átnézheted és módosíthatod.',
            'dashboard' => 'Tovább az áttekintőre',
        ],
        'closed' => [
            'title' => 'A varázsló be van zárva',
            'description' => 'A lépések állapota megmaradt, bármikor folytathatod, ahol abbahagytad.',
            'reopen' => 'Újranyitás',
        ],
        'empty' => [
            'title' => 'Nincs elvégezhető lépés',
            'description' => 'Ehhez a munkaterülethez most nincs vezetett beállítási lépés.',
        ],
        'company' => [
            'short_name' => 'Rövid név',
            'contact_name' => 'Kapcsolattartó',
            'contact_email' => 'Kapcsolattartó e-mail-címe',
            'contact_phone' => 'Kapcsolattartó telefonszáma',
            'invoice_notification_email' => 'Számlaértesítő e-mail-cím',
            'payment_method' => 'Alapértelmezett fizetési mód',
            'payment_terms' => 'Fizetési határidő (nap)',
        ],
        'region' => [
            'timezone' => 'Időzóna',
            'default_country' => 'Alapértelmezett ország',
            'default_country_inherit' => 'A cég országa',
            'company_country' => 'A cég országa: :country',
            'currency' => 'Pénznem: :currency. A pénznemet később nem érdemes váltani, mert a meglévő adatokat érinti.',
        ],
    ],
    'card' => [
        'title' => 'Fejezd be a beállítást',
        'description' => ':remaining lépés még hátravan, :done / :total kész.',
        'continue' => 'Folytatás',
        'dismiss' => 'Elrejtem',
    ],
];
