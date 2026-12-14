<?php

declare(strict_types=1);

return [
    'title' => 'Saját számlázó',
    'description' => 'A számlákat külső számlázó szolgáltató helyett ebből a rendszerből állítja ki.',
    'activated' => 'A saját számlázó be van kapcsolva.',
    'deactivated' => 'A saját számlázó ki van kapcsolva.',
    'status' => [
        'active' => 'Aktív',
        'inactive' => 'Nem aktív',
        'issuance_off' => 'A kiállítás ezen a telepítésen ki van kapcsolva. A bekapcsolás rögzül, de számla még nem állítható ki.',
        'declarations_unapproved' => 'A nyilatkozatok szövege még nincs jóváhagyva éles használatra, ezért a saját számlázó itt nem kapcsolható be.',
        'no_profile' => 'A cége országához nincs számlázási országprofil, ezért a saját számlázó nem kapcsolható be.',
    ],
    'profile' => [
        'heading' => 'Országprofil',
        'performs' => 'Amit a rendszer elvégez',
        'does_not_perform' => 'Amit a rendszer nem végez el',
        'readiness' => 'Kiállítás előtt hiányzik',
    ],
    'declarations' => [
        'heading' => 'Nyilatkozatok',
        'version' => 'Szövegverzió: :version',
        'items' => [
            'taxable_person' => 'Megerősítem, hogy a cég a kiállított számlák tekintetében adóalany.',
            'registered_in_online_invoicing' => 'Megerősítem, hogy a cég regisztrált az adóhatóság online számlázási rendszerében, ahol ez kötelező.',
            'retention_is_tenant_responsibility' => 'Tudomásul veszem, hogy a számlák törvényes ideig való megőrzése a cég felelőssége.',
            'buyer_consent_for_electronic_invoice' => 'Megerősítem, hogy a vevők hozzájárultak az elektronikus számla fogadásához, ahol ez szükséges.',
        ],
    ],
    'password' => 'Jelszó megerősítése',
    'activate' => 'Bekapcsolás',
    'deactivate' => 'Kikapcsolás',
    'series' => [
        'heading' => 'Számlatömb',
        'opened' => 'A számlatömb megnyílt.',
        'closed' => 'A számlatömb lezárva.',
        'prefix' => 'Előtag',
        'pattern' => 'Minta',
        'year' => 'Év',
        'sequence_width' => 'Sorszám jegyei',
        'open' => 'Tömb megnyitása',
        'close' => 'Lezárás',
        'next' => 'Következő szám: :next',
        'closed_label' => 'Lezárt',
        'unconfirmed' => 'A sorszámozási mintát a könyvelő még nem erősítette meg, ezért élesben tömb nem nyitható.',
        'errors' => [
            'numbering_not_confirmed' => 'A sorszámozási minta élesben még nincs megerősítve.',
            'not_activated' => 'Tömb nyitása előtt kapcsolja be a saját számlázót.',
            'open_series_exists' => 'Új tömb előtt zárja le a nyitott tömböt.',
            'prefix_taken' => 'Ezt az előtagot a cég egy tömbje már használta.',
            'series_closed' => 'A tömb már le van zárva, nem nyitható újra.',
            'profile_rejects_numbering' => 'Az országprofil ezt a számozást nem fogadja el.',
            'invalid_numbering' => 'Az előtag, a minta, az év vagy a jegyek száma érvénytelen.',
        ],
    ],
    'errors' => [
        'password_invalid' => 'A jelszó helytelen.',
        'declarations_not_approved' => 'A nyilatkozatok szövegét még nem hagyták jóvá éles használatra.',
        'no_country_profile' => 'A cége országához nincs számlázási profil.',
        'declarations_incomplete' => 'Minden nyilatkozatot el kell fogadni.',
    ],
];
