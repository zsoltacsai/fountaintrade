<?php

declare(strict_types=1);

return [
    'run_errors' => [
        'missing_right' => 'A NAV műszaki felhasználónak nincs joga a bejövő számlák lekérdezéséhez. Kérd meg a NAV Online Számla felületén a lekérdezési jogot, majd indítsd újra.',
        'credentials_rejected' => 'A NAV elutasította a műszaki felhasználó adatait. Ellenőrizd és igazold újra a NAV-kulcsokat.',
        'unavailable' => 'A NAV átmenetileg nem érhető el. A letöltés a következő futáskor folytatódik.',
        'too_many_pages' => 'Az időszakban a számlák száma meghaladta a biztonsági korlátot, ezért a letöltés megállt. Szűkítsd az időszakot.',
        'rejected' => 'A NAV elutasította a lekérdezést. A hibakód a futás adatai között látható.',
    ],
    'errors' => [
        'credentials_missing' => 'A kiválasztott környezethez nincs aktív NAV műszaki felhasználó. Add meg és igazold a NAV-kulcsokat, mielőtt letöltöd a bejövő számlákat.',
        'environment_unavailable' => 'A kiválasztott NAV-környezet ezen a platformon jelenleg nem érhető el, ezért nem indult NAV-hívás.',
        'sync_in_progress' => 'A bejövő számlák letöltése már fut. Várd meg a végét, utána indíthatsz újat.',
        'range_invalid' => 'A megadott időszak érvénytelen: a kezdő nap nem lehet a végnap után, és legfeljebb 1100 napot ölelhet fel.',
    ],
];
