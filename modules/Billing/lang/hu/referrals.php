<?php

declare(strict_types=1);

return [
    'title' => 'Ajánlás',
    'description' => 'Oszd meg a kódodat egy másik vállalkozással. Az első fizetésük megerősítése után az ajánlást ellenőrizzük és rögzítjük.',
    'link' => 'Ajánlások',
    'back' => 'Vissza az előfizetéshez',
    'your_code' => 'Az ajánlókódod',
    'attributed' => 'Első fizetésre vár',
    'qualified' => 'Teljesült',
    'reward_note' => 'Az ajánlott munkaterület első élő fizetése után mindkét fél egy havi csomagdíjat kap számlakreditként, ajánlónként legfeljebb 12 havi kreditig. A kreditet kézzel írjuk jóvá, nem automatikusan; a hiányzó adószámú ajánlás 90 napig marad felülvizsgálatra.',
    'code_unavailable' => 'Ajánlókódot akkor kapsz, ha a munkaterületnek fizetős előfizetése van.',
    'enter' => [
        'title' => 'Ajánlás útján érkeztél?',
        'description' => 'Add meg a kapott kódot az első fizetés előtt. Utólag nem módosítható.',
        'label' => 'Ajánlókód',
        'submit' => 'Kód használata',
    ],
    'errors' => [
        'unavailable' => 'Az ajánlás jelenleg nem érhető el.',
        'invalid_code' => 'Ez az ajánlókód érvénytelen.',
        'already_paying' => 'A kód csak az első fizetés előtt használható.',
        'already_attributed' => 'Ehhez a munkaterülethez már használtak ajánlókódot.',
    ],
];
