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
    'reward_note' => 'A jutalmat nem írjuk jóvá automatikusan. A teljesült ajánlásokat rögzítjük, a jutalmat veled külön egyeztetjük.',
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
