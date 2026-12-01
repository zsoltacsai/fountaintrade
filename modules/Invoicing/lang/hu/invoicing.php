<?php

declare(strict_types=1);

return [
    'nav' => 'Számlák',
    'title' => 'Piszkozat-számlák',
    'description' => 'Bérlői piszkozat-számlák rögzített vevő-pillanatképpel.',
    'drafted' => 'A(z) #:id számla létrehozva.',
    'updated' => 'A(z) #:id számla módosítva.',
    'deleted' => 'A(z) #:id számla törölve.',
    'empty' => 'Még nincs piszkozat-számla.',
    'delete_confirm' => 'Törlöd a(z) #:id piszkozat-számlát?',
    'help' => [
        'nav' => 'Számlázás súgó',
        'title' => 'Számlázás súgó',
        'intro' => 'Ez az oldal piszkozat-számlákat kezel. A piszkozat nem kiállított számla: nincs számlaszám, sorozat és PDF.',
        'buyer' => 'A vevő adatai (név, adószám, ország, irányítószám, város, cím) pillanatképként a számlára másolódnak. A számla későbbi módosítása más rekordot nem érint.',
        'lines' => 'Minden tételen leírás, mennyiség, nettó egységár és ÁFA-kulcs van. A nettó, ÁFA és bruttó összeget a központi ÁFA-számító adja a munkaterület pénznemében.',
        'permissions' => 'A Tulajdonos és a Vezető kezelheti a piszkozatokat. A kiállítás, a számozás, a szolgáltatók és a PDF későbbi szeletek.',
    ],
    'form' => [
        'buyer_name' => 'Vevő neve',
        'buyer_name_placeholder' => 'Vevő vagy cég neve',
        'buyer_tax_number' => 'Adószám',
        'buyer_tax_number_placeholder' => 'pl. 12345678-1-23',
        'buyer_country' => 'Országkód',
        'buyer_postal_code' => 'Irányítószám',
        'buyer_city' => 'Város',
        'buyer_address_line' => 'Cím',
        'note' => 'Megjegyzés',
        'note_placeholder' => 'Opcionális megjegyzés a piszkozathoz',
        'lines' => 'Tételek',
        'add_line' => 'Tétel hozzáadása',
        'description' => 'Leírás',
        'description_placeholder' => 'Tétel leírása',
        'quantity' => 'Mennyiség',
        'unit_price' => 'Nettó egységár',
        'vat_rate' => 'ÁFA-kulcs',
        'create' => 'Piszkozat létrehozása',
        'update' => 'Módosítások mentése',
        'cancel' => 'Mégse',
        'edit' => 'Szerkesztés',
        'delete' => 'Törlés',
    ],
    'totals' => [
        'net' => 'Nettó',
        'vat' => 'ÁFA',
        'gross' => 'Bruttó',
    ],
    'statuses' => [
        'draft' => 'Piszkozat',
    ],
    'errors' => [
        'empty_lines' => 'Adj hozzá legalább egy tételt.',
        'invalid_line' => 'Egy tétel érvénytelen: ellenőrizd a leírást, a mennyiséget és az egységárat.',
        'unknown_tenant' => 'A munkaterület nem oldható fel.',
    ],
];
