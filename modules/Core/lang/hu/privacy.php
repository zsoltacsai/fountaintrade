<?php

declare(strict_types=1);

return [
    'title' => 'Adatvédelmi jogrendszer',
    'description' => 'A munkaterület országa szerint rád vonatkozó adatvédelmi szabályok összefoglalója.',
    'draft_notice' => 'Tervezet: az összefoglaló tájékoztató jellegű sablon, jogászi jóváhagyásig nem tekinthető jogi tanácsnak.',
    'retention_unverified' => 'A számviteli megőrzési idő ennél az országnál még nincs könyvelővel megerősítve.',
    'state_law_unverified' => 'Az állami törvény tervezetként szerepel: jogász még nem erősítette meg.',
    'basis' => [
        'country' => 'Ország',
        'state' => 'Állam',
        'laws' => 'Irányadó szabályozás',
        'state_law' => 'Állami adatvédelmi törvény',
        'authority' => 'Felügyeleti hatóság',
    ],
    'duties' => [
        'title' => 'Határidők és kötelezettségek',
        'requests' => 'Érintetti kérelem megválaszolása',
        'requests_value' => ':days, indokolt esetben további :extension hosszabbítással.',
        'breach' => 'Adatvédelmi incidens bejelentése a hatóságnak',
        'breach_value' => 'legfeljebb :hours',
        'breach_none' => 'Államonként eltér.',
        'retention' => 'Számviteli bizonylatok megőrzése',
        'retention_value' => ':years',
    ],
    'consent' => [
        'title' => 'Sütik és követés',
        'opt_in' => 'Hozzájárulás-alapú (opt-in): elemző és marketing sütik csak előzetes hozzájárulással.',
        'opt_out' => 'Leiratkozás-alapú (opt-out): az „eladás és megosztás” tiltására külön lehetőség kell.',
        'gpc' => 'A Global Privacy Control jelzést tiszteletben tartjuk.',
        'sale_opt_out' => 'Az „Ne add el és ne oszd meg a személyes adataimat” lehetőség kötelező.',
    ],
    'transfers' => [
        'title' => 'Adattovábbítás és adatfeldolgozói szerződés',
        'scc' => 'Az EGT-n kívülre történő továbbítás általános szerződési feltételekkel (SCC).',
        'uk_addendum' => 'Az Egyesült Királyságot érintő továbbítás UK kiegészítéssel (Addendum).',
        'contractual_terms' => 'Szolgáltatói (service provider) szerződéses feltételek.',
        'annex' => 'Az adatfeldolgozói szerződés melléklete: :annex',
    ],
    'regimes' => [
        'eu' => [
            'name' => 'Európai Unió és EGT (GDPR)',
            'summary' => 'A munkaterület a GDPR hatálya alá tartozik: te vagy az adatkezelő, a platform az adatfeldolgozó.',
        ],
        'uk' => [
            'name' => 'Egyesült Királyság (UK GDPR)',
            'summary' => 'A munkaterületre az UK GDPR és a Data Protection Act 2018 vonatkozik; a felügyeleti hatóság az ICO.',
        ],
        'us' => [
            'name' => 'Egyesült Államok (állami törvények)',
            'summary' => 'Szövetségi szinten nincs általános adatvédelmi törvény; az állami törvények (pl. Kalifornia) államonként eltérnek.',
        ],
        'other' => [
            'name' => 'Egyéb ország',
            'summary' => 'Az országhoz nincs külön profil; a GDPR-hoz hasonló, szigorú alapszabályokat alkalmazzuk, helyi ellenőrzéssel.',
        ],
    ],
];
