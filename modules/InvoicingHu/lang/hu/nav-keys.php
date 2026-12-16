<?php

declare(strict_types=1);

return [
    'page' => [
        'title' => 'NAV műszaki felhasználó kezelése',
        'description' => 'A NAV Online Számla műszaki felhasználójának adatai titkosítva, környezetenként tárolódnak. Az új adatok csak sikeres tokenExchange ellenőrzés után lépnek a régiek helyére; sikertelen ellenőrzésnél a korábbiak maradnak.',
        'environment' => 'Környezet',
        'environment_test' => 'Teszt (api-test.onlineszamla.nav.gov.hu)',
        'environment_production' => 'Éles (api.onlineszamla.nav.gov.hu)',
        'environment_unavailable' => 'Az éles környezet a platformon még nincs engedélyezve.',
        'configured' => 'Aktív adatok: beállítva.',
        'not_configured' => 'Aktív adatok: nincsenek.',
        'verified_at' => 'Utolsó sikeres ellenőrzés: :time',
        'never_verified' => 'Az aktív adatokat még nem ellenőriztük.',
        'pending' => 'Ellenőrzésre váró adatok vannak mentve (24 órán belül törlődnek).',
        'last_attempt' => 'Az utolsó ellenőrzés hibakódja: :code',
        'login' => 'Technikai felhasználónév',
        'password' => 'Technikai felhasználó jelszava',
        'tax_number' => 'Adózó adószámának 8 jegyű törzsszáma',
        'signing_key' => 'XML aláírókulcs',
        'exchange_key' => 'XML cserekulcs (16 karakter)',
        'current_password' => 'A fiókod jelszava a megerősítéshez',
        'secret_handling' => 'Mind az öt adatot meg kell adni. A titkokat a felület nem olvassa vissza, és nem kerülnek naplóba.',
        'submit' => 'Mentés és ellenőrzés',
        'verify_pending' => 'Ellenőrzés újra',
        'discard_pending' => 'Függőben lévő adatok törlése',
        'revoke' => 'Az aktív kulcsok visszavonása',
        'revoke_description' => 'A visszavonás után ezzel a környezettel nem indul NAV-hívás, amíg új kulcsot nem igazolsz.',
    ],
    'activated' => 'A NAV műszaki felhasználó ellenőrzése sikerült, az új adatok aktívak.',
    'verification_failed' => 'A NAV műszaki felhasználó ellenőrzése nem sikerült, a korábbi adatok változatlanok.',
    'revoked' => 'Az aktív NAV-kulcsokat visszavontuk; NAV-hívás ezekkel többé nem indul.',
    'discarded' => 'A függőben lévő NAV-adatokat töröltük.',
    'errors' => [
        'password_invalid' => 'A jelszó nem megfelelő.',
        'two_factor_required' => 'A NAV-kulcsok kezeléséhez kétfaktoros belépés szükséges. Kapcsold be a fiókod biztonsági oldalán.',
        'tax_number_mismatch' => 'A megadott adószám nem egyezik a bérlő számlázási adataiban szereplő adószám első 8 számjegyével.',
        'nothing_pending' => 'Nincs függőben lévő NAV-adat.',
        'software_not_ready' => 'A platform NAV-szoftverazonosítója vagy szoftveradata nincs megfelelően beállítva, ezért most nem lehet kulcsot igazolni. Szólj a platform üzemeltetőjének.',
        'credentials_incomplete' => 'Add meg mind az öt NAV-adatot a megfelelő formában.',
    ],
];
