<?php

declare(strict_types=1);

return [
    'title' => 'Billingo beállítások',
    'nav' => 'Billingo beállítások',
    'description' => 'Számlatömbök, ÁFA-kódok és vevőpartnerek tenantonkénti beállítása.',
    'save' => 'Mentés',
    'delete' => 'Törlés',
    'saved' => 'A Billingo-beállítások mentve.',
    'deleted' => 'A Billingo-mapping törölve.',
    'catalog' => [
        'load' => 'V3-as számlatömbök és bankszámlák betöltése',
        'loading' => 'Betöltés…',
        'unavailable' => 'A Billingo v3 beállításai most nem tölthetők be.',
        'block_placeholder' => 'Válassz számlatömböt',
        'bank_placeholder' => 'Válassz bankszámlát',
    ],
    'seller_verification' => [
        'verify' => 'Kibocsátói adatok ellenőrzése',
        'verified' => 'A Billingo kibocsátói adatok egyeznek a tenant számlázási profiljával.',
        'pending' => 'A kibocsátói adatok ellenőrzése még nem történt meg.',
        'unavailable' => 'A Billingo kibocsátói adatai most nem ellenőrizhetők.',
        'mismatch' => 'A Billingo profil vagy bankszámla nem egyezik a tenant számlázási profiljával.',
    ],
    'settings' => [
        'title' => 'Számlázási beállítások',
        'invoice_block' => 'Számlatömb azonosítója',
        'bank_account' => 'Eladói bankszámla azonosítója',
    ],
    'errors' => [
        'vat_code_mismatch' => 'A Billingo ÁFA-kódnak egyeznie kell az ÁFA-kulccsal: a százalékos kód ugyanazt a kulcsot kívánja, a többi kód csak 0%-os kulcshoz használható.',
    ],
    'vat' => [
        'title' => 'ÁFA-kód megfeleltetések',
        'empty' => 'Nincs beállított ÁFA-megfeleltetés.',
        'canonical_code' => 'Kanonikus ÁFA-kulcs kódja',
        'rate_basis_points' => 'Kulcs bázispontban',
        'provider_code' => 'Billingo ÁFA-kód',
    ],
    'partner' => [
        'title' => 'Vevő partner megfeleltetése',
        'empty' => 'Billingo-partner hozzárendelése előtt hozz létre egy számlát.',
        'invoice' => 'Számla vevője',
        'provider_id' => 'Billingo partnerazonosító',
        'unavailable' => 'A Billingo-partner most nem ellenőrizhető. Próbáld újra később.',
        'mismatch' => 'A Billingo-partner nem egyezik a számla vevőjével (név vagy adószám).',
    ],
];
