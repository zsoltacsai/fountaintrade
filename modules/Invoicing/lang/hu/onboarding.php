<?php

declare(strict_types=1);

return [
    'mode' => [
        'title' => 'Számlázás',
        'description' => 'Hogyan számláznál? Itt csak a módot választod, a részleteket, például a hozzáféréseket a számlázó beállításaiban adod meg.',
        'legend' => 'Hogyan szeretnél számlázni?',
        'options' => [
            'none' => [
                'label' => 'Egyelőre nem számlázok',
                'help' => 'Kihagyhatod, és később bármikor beállíthatod.',
            ],
            'external' => [
                'label' => 'Külső számlázó szolgáltató',
                'help' => 'Meglévő számlázó szolgáltatód összekötése. A mentés után a beállító oldalra viszünk.',
            ],
            'own' => [
                'label' => 'Saját számlázó',
                'help' => 'A Vendolum saját számlázója. A bekapcsolást a beállító oldalon erősíted meg.',
            ],
        ],
    ],
];
