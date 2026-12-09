<?php

declare(strict_types=1);

return [
    'title' => 'Adatvédelmi sablonok',
    'description' => 'Kitölthető dokumentumok a saját vásárlóid és nyilvántartásaid számára, a cégadataiddal és az országod szabályaival előtöltve.',
    'draft_notice' => 'Tervezet: ezek a sablonok nem jogi tanácsok, és jogász jóváhagyásáig nem kötelező erejűek. Használat előtt minden mondatot vess össze azzal, ahogyan a vállalkozásod valóban kezeli az adatokat.',
    'untranslated_notice' => 'Ez a szöveg az eredeti nyelvén látható.',
    'items' => [
        'customer_privacy_notice' => 'A tájékoztató, amelyet a vásárlóid olvasnak, amikor az adataikat kezeled (bolt, számla, hűségprogram).',
        'processing_record' => 'Az adatkezelési tevékenységek nyilvántartása, amelyet a GDPR 30. cikke az adatkezelőtől megkövetel.',
        'request_responses' => 'Levelek az érintetti kérelmek visszaigazolására, megválaszolására, meghosszabbítására és elutasítására.',
    ],
    'actions' => [
        'download' => 'Letöltés',
        'preview' => 'Előnézet',
        'response' => 'Válaszlevelek',
    ],
    'download' => [
        'draft_line' => 'Tervezet: ez a sablon nem jogi tanács, és jogász jóváhagyásáig nem kötelező erejű.',
    ],
    'deadline' => [
        'within' => ':days napon belül',
        'extension' => 'további :days nappal',
    ],
    'consent' => [
        'opt_in' => 'Az analitikai és marketing sütiket csak a látogató előzetes hozzájárulása után használjuk (opt-in).',
        'opt_out' => 'Az analitikai és marketing sütiket addig használhatjuk, amíg a látogató ki nem lép (opt-out), és biztosítjuk a „továbbértékesítés és megosztás” letiltásának lehetőségét; a Global Privacy Control jelzést tiszteletben tartjuk.',
    ],
    'breach' => [
        'none' => 'az irányadó állami jogszabály szerinti határidőn belül',
        'hours' => ':hours órán belül',
    ],
    'retention' => [
        'unverified' => '(Az országodra érvényes számviteli megőrzési időt könyvelő még nem erősítette meg; használat előtt ellenőrizd.)',
    ],
    'rights' => [
        'eu' => 'Kérheted a rád vonatkozó személyes adatokhoz való hozzáférést, azok helyesbítését, törlését, az adatkezelés korlátozását és az adatok hordozhatóságát, tiltakozhatsz az adatkezelés ellen, és hozzájárulásodat bármikor visszavonhatod, ami nem érinti a visszavonás előtti adatkezelés jogszerűségét (GDPR 15–22. és 7. cikk (3) bekezdés).',
        'uk' => 'Kérheted a rád vonatkozó személyes adatokhoz való hozzáférést, azok helyesbítését, törlését, az adatkezelés korlátozását és az adatok hordozhatóságát, tiltakozhatsz az adatkezelés ellen, és hozzájárulásodat bármikor visszavonhatod (UK GDPR).',
        'us' => 'A lakóhelyed szerinti államtól függően jogod lehet megtudni, milyen személyes információt gyűjtünk és hogyan használjuk, hozzáférni és helyesbíteni, törölni, kilépni a személyes információd eladásából vagy megosztásából, és nem érhet hátrány e jogaid gyakorlása miatt.',
        'other' => 'Kérdezheted, milyen személyes adatot tárolunk rólad, kérheted a helyesbítést, a törlést, ha nem vagyunk megőrzésre kötelezve, és azt, hogy a kifogásolt célokra ne használjuk. A helyi jog további jogokat adhat.',
    ],
    'bases' => [
        'gdpr' => 'Az alábbi jogalapokra támaszkodunk: a veled kötött szerződés teljesítése, jogi kötelezettség teljesítése (például számviteli szabályok), a jogos érdekeink, ha a te jogaid nem elsőbbségűek, és a hozzájárulásod, ha hozzájárulást kérünk.',
        'us' => 'Személyes információt azért gyűjtünk és használunk, hogy az általad kért termékeket és szolgáltatásokat nyújtsuk, jogi kötelezettségeknek (például adó- és számviteli szabályoknak) megfeleljünk, a csalást megelőzzük, és ahol egyetértesz, marketing célra.',
        'other' => 'A személyes adatokat a veled kötött szerződés teljesítéséhez, jogi kötelezettségek (például számviteli szabályok) teljesítéséhez, jogos üzleti érdekeinkhez és ha hozzájárulást kérünk, a hozzájárulásoddal kezeljük.',
    ],
    'transfers' => [
        'scc' => 'Ha személyes adatot az Európai Gazdasági Térségen kívülre továbbítunk, az Európai Bizottság megfelelőségi határozatára vagy általános szerződési feltételekre (SCC) támaszkodunk.',
        'uk_addendum' => 'Ha személyes adatot az Egyesült Királyságon kívülre továbbítunk, megfelelőségi szabályozásra vagy az általános szerződési feltételekhez fűzött brit nemzetközi adattovábbítási kiegészítésre (UK Addendum) támaszkodunk.',
        'contractual_terms' => 'A szolgáltatóink a személyes adatot csak a nekünk nyújtott szolgáltatásra használhatják, írásbeli szerződéses feltételek mellett.',
    ],
];
