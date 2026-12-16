<?php

declare(strict_types=1);

return [
    'performs' => [
        'scope_check' => 'Kiállítás előtt ellenőrzi, hogy a számla az első kiadás hatókörébe esik-e (belföldi vevő, forint, 27%, 18%, 5% és alanyi adómentes eladó).',
        'mandatory_content' => 'Ellenőrzi az Áfa tv. 169. §-a szerinti kötelező adattartalom meglétét.',
        'legal_texts' => 'A kötelező jogszabályi szövegeket a számlára írja.',
    ],
    'does_not_perform' => [
        'reporting' => 'Az adatszolgáltatást a NAV felé még nem végzi.',
        'out_of_scope' => 'A hatókörön kívüli ügyleteket (külföldi vevő, export, fordított adózás, előleg, pénzforgalmi elszámolás stb.) elutasítja, nem találgat.',
        'accounting_advice' => 'Nem ad adózási vagy könyvelési tanácsot; a számla tartalmáért a kiállító felel.',
    ],
];
