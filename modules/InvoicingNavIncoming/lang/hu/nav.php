<?php

declare(strict_types=1);

return [
    'settings_link' => 'NAV Online Számla beállítások',
    'title' => 'NAV Online Számla hozzáférés',
    'description' => 'A technikai felhasználó titkosítva, munkaterületenként tárolódik. A kapcsolatpróba kizárólag a NAV sandboxot hívja.',
    'sandbox_title' => 'Sandbox kapcsolat',
    'sandbox_description' => 'A próba tokenExchange kérést küld, számlát nem hoz létre és nem küld be.',
    'configured' => 'A hozzáférés be van állítva.',
    'not_configured' => 'A hozzáférés még nincs teljesen beállítva.',
    'test_connection' => 'Sandbox kapcsolat ellenőrzése',
    'login' => 'Technikai felhasználónév',
    'tax_number' => 'Adózó adószámának 8 jegyű törzsszáma',
    'password' => 'Technikai felhasználó jelszava',
    'signing_key' => 'XML aláírókulcs',
    'exchange_key' => 'XML cserekulcs (16 karakter)',
    'secret_handling' => 'Mentéskor az üres mezők megtartják a korábban tárolt értéket. A titkokat a felület nem olvassa vissza.',
    'save' => 'Titkos hozzáférés mentése',
    'saved' => 'A NAV-hozzáférés titkosítva elmentve.',
    'credentials_required' => 'Első mentéskor ezt a mezőt is ki kell tölteni.',
    'connection_success' => 'A NAV Online Számla sandbox hitelesítette a technikai felhasználót.',
    'connection_failed' => 'A sandbox kapcsolat vagy a hitelesítés nem sikerült. A NAV válaszának részleteit a rendszer nem jeleníti meg.',
];
