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
    'settings' => [
        'title' => 'Számlázási beállítások',
        'invoice_block' => 'Számlatömb azonosítója',
        'bank_account' => 'Eladói bankszámla azonosítója',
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
    ],
];
