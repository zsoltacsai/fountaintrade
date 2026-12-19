<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'Éles NAV eNyugta kapcsolat',
        'description' => 'Az éles használatot jóváhagyni és az éles műszaki felhasználót tárolni csak a bérlő Tulajdonosa tudja. Az éles NAV-hosztra semmi nem megy, amíg a platformkapcsoló, az éles funkció-flag és a te jóváhagyásod mind meg nincs.',
        'platform_disabled' => 'Az éles NAV eNyugta kapcsolat a platformon még nincs bekapcsolva, ezért nem hagyható jóvá és nem ellenőrizhető.',
        'secret_handling' => 'Az öt adatot mentés előtt a NAV-nál ellenőrizzük. A titkokat a felület nem olvassa vissza, és nem kerülnek naplóba.',
    ],
    'approval' => [
        'title' => 'Éles használat jóváhagyása',
        'not_approved' => 'Az éles használat nincs jóváhagyva.',
        'approved_at' => 'Az éles használatot jóváhagytad: :time.',
        'open_work' => ':count éles beküldés még nyitott, ezért a jóváhagyás most nem vonható vissza.',
        'confirmation' => 'A megerősítéshez írd be a cég adószámát vagy pontos nevét',
        'confirmation_hint' => 'Cég: :name, adószám: :tax',
        'submit' => 'Éles használat jóváhagyása',
        'revoke' => 'A jóváhagyás visszavonása',
        'revoke_description' => 'A visszavonás után az éles hoszt ennél a bérlőnél nem használható és nem ellenőrizhető. Amíg éles beküldés nyitott, a visszavonás megtagadva.',
        'approved' => 'Az éles használatot jóváhagytuk.',
        'revoked' => 'Az éles használat jóváhagyását visszavontuk.',
    ],
    'credentials' => [
        'title' => 'Éles műszaki felhasználó',
        'configured' => 'Éles hitelesítők: mentve.',
        'not_configured' => 'Éles hitelesítők: nincsenek.',
        'verified_at' => 'A NAV-nál ellenőrizve: :time.',
        'needs_approval' => 'Előbb hagyd jóvá az éles használatot.',
        'login' => 'Technikai felhasználónév',
        'password' => 'Technikai felhasználó jelszava',
        'tax_number' => 'Adószám (az első 8 számjegyet a cég adataival vetjük össze)',
        'signing_key' => 'XML aláírókulcs',
        'exchange_key' => 'XML cserekulcs',
        'current_password' => 'A fiókod jelszava a megerősítéshez',
        'submit' => 'Ellenőrzés a NAV-nál és mentés',
        'revoke' => 'Az éles hitelesítők törlése',
        'saved' => 'Az éles hitelesítőket a NAV-nál ellenőriztük és elmentettük.',
        'revoked' => 'Az éles hitelesítőket töröltük.',
    ],
    'errors' => [
        'two_factor_required' => 'Ehhez kétfaktoros belépés szükséges. Kapcsold be a fiókod biztonsági oldalán.',
        'password_invalid' => 'A jelszó nem megfelelő.',
        'confirmation_mismatch' => 'A beírt szöveg nem egyezik a cég adószámával vagy pontos nevével.',
        'not_approved' => 'Előbb hagyd jóvá az éles használatot.',
        'credentials_incomplete' => 'Add meg mind az öt NAV-adatot.',
        'tax_number_mismatch' => 'Az adószám nem egyezik a bérlő számlázási adataiban szereplő adószám első 8 számjegyével.',
        'verification_failed' => 'A NAV nem fogadta el a hitelesítőket, ezért semmit nem mentettünk. Ellenőrizd az öt adatot, és próbáld újra.',
        'production_work_open' => 'A jóváhagyás nem vonható vissza, amíg éles beküldés nyitott.',
    ],
    'guard' => [
        'open_work' => ':count nyitott éles eNyugta-beküldés van. Az éles flag kikapcsolása után ezek nem jutnának el a NAV-hoz. Várd meg, amíg lezárulnak.',
        'user_scope' => 'Az éles eNyugta-flag csak platform- vagy bérlőszinten értelmezett, felhasználói felülírás nem engedélyezett.',
    ],
];
